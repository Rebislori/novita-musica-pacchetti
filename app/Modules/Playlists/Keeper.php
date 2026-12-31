<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Tiene insieme le playlist di Plex e ciò che il programma ne sa: prima guarda cosa è cambiato lì, poi scrive (S-PLA-16). */
final class Keeper
{
    /** Prima si aggiunge al gradino dopo, poi si toglie da quello prima (S-PLA-17, S-PLA-21). */
    private const array WRITING_ORDER = [PlaylistKind::ArtistsToJudge, PlaylistKind::HeartedAlbums, PlaylistKind::Samples];

    /** @var list<int> i brani spariti di cui non si sa ancora se li ha tolti il proprietario */
    private array $doubts = [];

    public function __construct(private readonly Plex $plex, private readonly string $server) {}

    /** Ciò che il proprietario ha tolto non torna; ciò che è sparito da sé si rimette (S-PLA-08, S-PLA-16). */
    public function observe(CarbonImmutable $now): void
    {
        $playlists = array_map(Playlist::of(...), self::WRITING_ORDER);

        if (array_any($playlists, fn (Playlist $playlist): bool => $playlist->server !== $this->server)) {
            $this->startOver($now);

            return;
        }

        $placed = LibraryAlbum::query()->whereHas('placements.placedTracks', fn (Builder $track) => $track->whereNotNull('placed_as'))->count();
        $lost = [];

        foreach ($playlists as $playlist) {
            $lost += $playlist->plex_id === null ? [] : $this->compare($playlist, $playlist->plex_id, $now);
        }

        // Uno o pochi: Lidarr ha messo file migliori. Quasi tutti insieme: Plex ha rifatto la libreria, o è tornato a una sua
        // copia, e possono essere cambiati i numeri di ogni album, anche di quelli usciti dalle playlist.
        if (count($lost) > 1 && 2 * count($lost) >= $placed) {
            $this->lookAgain(LibraryAlbum::query(), $now);
        }

        JudgedArtist::dismissRemoved();
    }

    /** Ora che i file si sono ricercati: chi ha ancora il suo numero è lo stesso brano, e lo ha tolto il proprietario (S-PLA-08). */
    public function settleDoubts(): void
    {
        $removed = PlacedTrack::query()->whereKey($this->doubts)->with('track.album')->get()
            ->filter(fn (PlacedTrack $placed): bool => $placed->track->album->waiting_since === null && $placed->placed_as === $placed->track->plex_id);

        PlacedTrack::query()->whereKey($removed->modelKeys())->update(['is_wanted' => false, 'placed_as' => null]);
    }

    public function write(CarbonImmutable $now): void
    {
        foreach (self::WRITING_ORDER as $kind) {
            if ($kind === PlaylistKind::Samples) {
                $this->letGoOfPassed();
            }

            $this->writeOne(Playlist::of($kind), $now);
        }
    }

    /**
     * Prima che un cuore sposti un album si guarda se il numero è ancora il suo: di uno che il proprietario aveva tolto
     * nessuno si accorge quando Plex lo dà a un'altra musica (S-PLA-16).
     *
     * @param  Collection<int, LibraryAlbum>  $albums
     */
    public function check(Collection $albums, CarbonImmutable $now): void
    {
        foreach ($albums as $album) {
            $tracks = $album->tracksInPlex();
            $inPlex = [];

            foreach ($tracks->unique('plex_album_id') as $track) {
                $inPlex += $this->plex->tracksOfAlbum($track->plex_album_id);
            }

            if (! $tracks->every(fn (LibraryTrack $track): bool => $track->isAmong($inPlex))) {
                $this->lookAgain(LibraryAlbum::query()->whereKey($album->id), $now);
            }
        }
    }

    /** Un album passato avanti esce intero da «Novità», ma solo quando di là c'è davvero: Plex può averlo rifiutato (S-PLA-17). */
    private function letGoOfPassed(): void
    {
        PlacedTrack::wantedIn(PlaylistKind::Samples)
            ->whereIn('placement_id', Placement::query()->whereIn('library_album_id', Placement::settledIn(PlaylistKind::HeartedAlbums)->select('library_album_id'))->select('id'))
            ->update(['is_wanted' => false]);
    }

    /**
     * I loro numeri in Plex possono non valere più: al prossimo confronto si ricercano dai file.
     *
     * @param  Builder<LibraryAlbum>  $albums
     */
    private function lookAgain(Builder $albums, CarbonImmutable $now): void
    {
        $albums->has('placements')->whereNull('waiting_since')->update(['waiting_since' => $now->utc()]);
    }

    /** Un altro Plex: lì le playlist si rifanno intere, senza ciò che il proprietario aveva tolto. */
    private function startOver(CarbonImmutable $now): void
    {
        DB::transaction(function () use ($now): void {
            Playlist::query()->update(['plex_id' => null, 'server' => $this->server]);
            PlacedTrack::query()->update(['placed_as' => null]);
            LibraryTrack::query()->update(['plex_id' => null]);
            LibraryAlbum::query()->has('placements')->update(['waiting_since' => $now->utc()]);
        });
    }

    /** @return array<int, true> gli album di cui è sparito qualcosa senza che lo togliesse il proprietario, o così può essere */
    private function compare(Playlist $playlist, int $plexId, CarbonImmutable $now): array
    {
        $places = $this->plex->playlist($plexId);
        $placed = $playlist->placedTracks()->with('track.album')->whereNotNull('placed_as')->get();

        if ($places === null) {
            // L'ha cancellata il proprietario, oppure Plex è tornato a una copia di prima che nascesse.
            $lost = array_fill_keys($placed->map(fn (PlacedTrack $placed): int => $placed->track->library_album_id)->all(), true);
            DB::transaction(function () use ($playlist, $lost, $now): void {
                $playlist->forget();
                $this->lookAgain(LibraryAlbum::query()->whereKey(array_keys($lost)), $now);
            });

            return $lost;
        }

        $missing = $placed->reject(fn (PlacedTrack $placed): bool => isset($places[$placed->placed_as]));
        $lost = [];

        foreach ($missing->groupBy('track.plex_album_id') as $albumId => $ofAlbum) {
            $inPlex = $this->plex->tracksOfAlbum((int) $albumId);
            $lost += DB::transaction(fn (): array => $this->explain($ofAlbum, $inPlex, $now));
        }

        return $lost;
    }

    /**
     * @param  Collection<int, PlacedTrack>  $missing
     * @param  array<int, PlexTrack>  $inPlex
     * @return array<int, true>
     */
    private function explain(Collection $missing, array $inPlex, CarbonImmutable $now): array
    {
        $lost = [];

        foreach ($missing as $placed) {
            $track = $placed->track;
            $isNumberThere = $placed->placed_as === $track->plex_id && isset($inPlex[$track->plex_id]);

            // Lo stesso numero in un'altra cartella: Lidarr le ha cambiato nome, o ora è di un'altra musica. Lo si sa
            // quando si ritrovano i file: fino ad allora non si rimette, e l'album conta tra gli spariti una volta sola.
            if ($isNumberThere && ! $track->isAmong($inPlex)) {
                $this->doubts[] = $placed->id;
                $lost += $track->album->waiting_since === null ? [$track->library_album_id => true] : [];

                continue;
            }

            if ($isNumberThere) {
                $placed->is_wanted = false;
            } else {
                $lost[$track->library_album_id] = true;
            }

            $placed->placed_as = null;
            $placed->save();
        }

        $this->lookAgain(LibraryAlbum::query()->whereKey(array_keys($lost)), $now);

        return $lost;
    }

    private function writeOne(Playlist $playlist, CarbonImmutable $now): void
    {
        $tracks = $playlist->inOrder($playlist->currentTracks());
        $places = $playlist->plex_id === null ? [] : $this->plex->playlist($playlist->plex_id) ?? [];
        $wanted = [];
        $new = [];
        $old = [];

        foreach ($tracks as $placed) {
            $target = $placed->target();

            if ($target !== null) {
                $wanted[$target] ??= $playlist->groupOf($placed);

                // Di un album che Plex deve ancora ritrovare i numeri possono non valere più: si aspetta. Uno che c'era e
                // non c'è più lo spiega il prossimo confronto.
                if (! isset($places[$target]) && $placed->placed_as !== $target && $placed->placement->album->waiting_since === null) {
                    $new[$target] = $placed->placement->library_album_id;
                }
            }

            if ($placed->placed_as !== null && isset($places[$placed->placed_as])) {
                $old[$placed->placed_as] = $places[$placed->placed_as];
            }
        }

        $old = array_diff_key($old, $wanted);
        $this->change($playlist, $new, $old);
        $id = $playlist->plex_id;

        if ($id !== null) {
            $places = $new === [] && $old === [] ? $places : $this->plex->playlist($id) ?? [];
            $playlist->confirm($tracks, $places, array_intersect_assoc($old, $places));
            $this->sort($playlist, $id, $places, $wanted, array_keys($new));
        }

        // Plex non li ha presi: il loro numero non è più quello.
        $this->lookAgain(LibraryAlbum::query()->whereKey(array_diff_key($new, $places)), $now);
    }

    /**
     * @param  array<int, int>  $new  i brani da aggiungere, con il loro album
     * @param  array<int, int>  $old  quelli da togliere, con il loro posto
     */
    private function change(Playlist $playlist, array $new, array $old): void
    {
        if ($playlist->plex_id === null) {
            $new = $this->create($playlist, $new);
        }

        if ($playlist->plex_id !== null) {
            $this->plex->add($playlist->plex_id, array_keys($new));

            foreach ($old as $place) {
                $this->plex->remove($playlist->plex_id, $place);
            }
        }
    }

    /**
     * Nasce con il suo primo brano; se Plex lo rifiuta, si prova con quello di un altro album.
     *
     * @param  array<int, int>  $new
     * @return array<int, int> i brani che restano da aggiungere
     */
    private function create(Playlist $playlist, array $new): array
    {
        foreach (array_keys(array_unique($new)) as $first) {
            $playlist->plex_id = $this->plex->createPlaylist($playlist->kind->title(), $first);

            if ($playlist->plex_id !== null) {
                $playlist->save();
                unset($new[$first]);

                break;
            }
        }

        return $new;
    }

    /**
     * @param  array<int, int>  $places
     * @param  array<int, string>  $wanted
     * @param  list<int>  $new
     */
    private function sort(Playlist $playlist, int $id, array $places, array $wanted, array $new): void
    {
        $current = array_keys($places);
        $target = $playlist->kind === PlaylistKind::Samples
            ? PlaylistOrder::ours($current, array_keys($wanted))
            : PlaylistOrder::inserted($current, $wanted, array_values(array_intersect($new, $current)));

        foreach (PlaylistOrder::moves($current, $target) as $track => $after) {
            $this->plex->move($id, $places[$track], $after === null ? null : $places[$after]);
        }
    }
}
