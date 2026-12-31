<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Downloads\AlbumRefused;
use App\Modules\Downloads\DeletedAlbum;
use App\Modules\Downloads\Lidarr;
use App\Modules\Downloads\LidarrAlbum;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fa cancellare a Lidarr i dischi arrivati all'ottavo giorno in «Da cancellare», l'ultima cosa di ogni giro. È l'unica
 * azione del programma che toglie della musica: nel dubbio non la fa, e riprova al giro dopo (S-PLA-28, S-PLA-29).
 */
final readonly class Eraser
{
    /** In un giorno, contando quelli rimasti a metà (S-PLA-32). */
    public const int MOST_A_DAY = 5;

    /** Cosa non va nel cestino, l'ultima volta che Lidarr lo ha detto. */
    private const string BIN_PROBLEM = 'playlists.bin_problem';

    public function __construct(private Lidarr $lidarr, private Plex $plex, private PlexConnection $connection) {}

    /** Il cestino si guarda anche prima che scada un disco: così c'è il tempo di metterlo a posto (S-PLA-30). */
    public function run(CarbonImmutable $now): void
    {
        if (Deletion::open()->doesntExist()) {
            Cache::forget(self::BIN_PROBLEM);

            return;
        }

        $due = Deletion::due($now);
        $underway = $due->whereNotNull('started_at')->count();
        $free = self::MOST_A_DAY - DeletedAlbum::countOn($now) - $underway;

        if (! $this->isBinFine()) {
            return;
        }

        foreach ($due as $deletion) {
            $isStarted = $deletion->started_at !== null;

            if (($isStarted || $free > 0) && $this->isBinFine() && $this->erase($deletion, $now) && ! $isStarted) {
                $free--;
            }
        }
    }

    /** @return string|null cosa non va nel cestino di Lidarr: finché non è a posto non si cancella niente */
    public static function binProblem(): ?string
    {
        $problem = Cache::get(self::BIN_PROBLEM);

        return is_string($problem) ? $problem : null;
    }

    /** @phpstan-impure tra un disco e l'altro può cambiare */
    private function isBinFine(): bool
    {
        $problem = $this->lidarr->recycleBin()->problem();
        Cache::forever(self::BIN_PROBLEM, $problem);

        return $problem === null;
    }

    /** @return bool vero se la cancellazione è cominciata */
    private function erase(Deletion $deletion, CarbonImmutable $now): bool
    {
        $seen = $this->lidarr->find($deletion->album->lidarr_id, $deletion->album->catalog_code);
        $files = $seen === null ? [] : $this->lidarr->filesByNumber($seen);
        $obstacle = $this->obstacleTo($deletion, $seen, $files);

        if ($obstacle === Obstacle::DifferentFiles && $deletion->started_at !== null) {
            // Era a metà, ma i file sono altri, o in Plex hanno altri numeri: con quelli di prima un cuore non si vedrebbe.
            $deletion->startAgain($now);
        } elseif ($obstacle !== null) {
            $deletion->stickOn($obstacle, $now);
        }

        if ($obstacle === Obstacle::Gone) {
            // Senza Lidarr i numeri nuovi di Plex non si ritrovano: un cuore si cerca almeno sugli stessi file.
            $this->isSavedOnACopy($deletion, $this->filesOf($deletion->album), $now);
        }

        // Per ultimo ciò che può cambiare il proprietario.
        if ($obstacle !== null || ! $this->isStillWanted($deletion, $files, $now)) {
            return false;
        }

        $deletion->started_at ??= $now->utc();
        $deletion->files ??= array_keys($files);
        $deletion->has_begun = true;
        $deletion->save();
        $refusal = $seen === null || $files === [] ? '' : $this->deleteFiles($seen, $files);

        // Lidarr può averne cancellata una parte, o tutti e poi dare errore: lo dicono i file rimasti.
        if ($seen !== null && $this->lidarr->filesByNumber($seen) !== []) {
            $deletion->stickOn(Obstacle::NotDeleted, $now, $refusal);
        } else {
            $this->finish($deletion, $now);
        }

        return true;
    }

    /** @param array<int, string> $files */
    private function obstacleTo(Deletion $deletion, ?LidarrAlbum $seen, array $files): ?Obstacle
    {
        if ($seen === null) {
            return $deletion->started_at !== null && ! $this->isInPlex($deletion->album) ? null : Obstacle::Gone;
        }

        return match (true) {
            isset($this->lidarr->queue()[$seen->id]) => Obstacle::Queued,
            ! $this->areItsFiles($deletion, $files) => Obstacle::DifferentFiles,
            default => null,
        };
    }

    /** Almeno un suo brano c'è ancora: con il numero che si conosce, o con un altro ma lo stesso file. */
    private function isInPlex(LibraryAlbum $album): bool
    {
        return array_intersect_key($this->plex->tracksAround($album), $album->tracksInPlex()->keyBy('plex_id')->all()) !== []
            || new Finder($this->plex)->copies($album, $this->filesOf($album)) !== [];
    }

    /** @return list<string> i file come li ricorda il programma, quando Lidarr non li sa più dire */
    private function filesOf(LibraryAlbum $album): array
    {
        return array_values($album->tracks->map(fn (LibraryTrack $track): string => $track->path)->all());
    }

    /**
     * Prima smette di seguirlo, se no Lidarr lo riscaricherebbe subito.
     *
     * @param  array<int, string>  $files
     * @return string perché Lidarr non ha voluto, o niente
     */
    private function deleteFiles(LidarrAlbum $album, array $files): string
    {
        try {
            $this->lidarr->unfollow($album->id);
            $this->lidarr->deleteFiles(array_keys($files));
        } catch (AlbumRefused $refusal) {
            return $refusal->getMessage();
        }

        return '';
    }

    /**
     * I suoi brani in Plex sono proprio i file che Lidarr cancellerebbe? Di uno rimasto a metà, quelli che restano: gli altri
     * Plex può vederli ancora.
     *
     * @param  array<int, string>  $files
     */
    private function areItsFiles(Deletion $deletion, array $files): bool
    {
        $wanted = [];

        foreach ($files as $path) {
            $wanted[basename($path)][] = $path;
        }

        $inPlex = $this->plex->tracksAround($deletion->album);
        $found = $deletion->album->tracksInPlex()->map(fn (LibraryTrack $track): ?string => ($inPlex[$track->plex_id] ?? null)?->fileAmong($wanted));
        $isWhole = $deletion->started_at === null
            ? $files !== [] && ! $found->containsStrict(null)
            : array_diff(array_keys($files), $deletion->files ?? []) === [];

        return $isWhole && $found->filter()->unique()->count() === count($files);
    }

    /**
     * Il disco è ancora intero nella playlist, con la sua faccina triste e senza un cuore più nuovo: si rilegge tutto adesso.
     * Se lo ha salvato in questo momento, al giro dopo esce dalla playlist.
     *
     * @param  array<int, string>  $files
     */
    private function isStillWanted(Deletion $deletion, array $files, CarbonImmutable $now): bool
    {
        $placement = $deletion->placement();
        $places = $placement?->playlist->plex_id === null ? [] : $this->plex->playlist($placement->playlist->plex_id) ?? [];
        $isWhole = $placement?->placedTracks->whereNotNull('placed_as')->every(fn (PlacedTrack $placed): bool => isset($places[$placed->placed_as])) === true;

        return $isWhole && ! $this->verdicts()->isSaved($deletion) && ! $this->isSavedOnACopy($deletion, array_values($files), $now);
    }

    /**
     * Il cuore può essere su una copia in un'altra libreria, o l'album e l'artista avere un altro numero: gli altri giri non
     * lo vedono, e il disco si salva qui.
     *
     * @param  list<string>  $files
     */
    private function isSavedOnACopy(Deletion $deletion, array $files, CarbonImmutable $now): bool
    {
        $verdicts = $this->verdicts();
        $isSaved = $verdicts->hearts->lastAround(new Finder($this->plex)->copies($deletion->album, $files)) >= $deletion->face_at->getTimestamp();

        if ($isSaved) {
            DB::transaction(fn () => $verdicts->saveByHeart($deletion, $now));
        }

        return $isSaved;
    }

    /** Cuori e faccine riletti adesso. */
    private function verdicts(): Verdicts
    {
        $faces = SadFaces::in($this->plex);

        return new Verdicts($this->plex, Hearts::in($this->plex, $this->connection->since, $faces), $faces);
    }

    private function finish(Deletion $deletion, CarbonImmutable $now): void
    {
        $album = $deletion->album;

        DB::transaction(function () use ($deletion, $album, $now): void {
            DeletedAlbum::record($album->catalog_code, $album->artist, $album->title, $deletion->created_at, $now);
            PlacedTrack::query()->whereIn('placement_id', $album->placements->modelKeys())->update(['is_wanted' => false]);
            $deletion->deleted_at = $now->utc();
            $deletion->save();
        });

        Log::warning(__('playlists.log_deleted', ['title' => $album->title, 'artist' => $album->artist, 'day' => Display::date($now)]));
    }
}
