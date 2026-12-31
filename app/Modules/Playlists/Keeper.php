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
    /** Prima si aggiunge a «Da cancellare» e al gradino dopo, poi si toglie da quello prima (S-PLA-17, S-PLA-21, S-PLA-24). */
    private const array WRITING_ORDER = [PlaylistKind::AlbumsToDelete, PlaylistKind::ArtistsToJudge, PlaylistKind::HeartedAlbums, PlaylistKind::Samples];

    /** @var list<int> i brani spariti di cui non si sa ancora se li ha tolti il proprietario */
    private array $doubts = [];

    public function __construct(private readonly Plex $plex, private readonly string $server) {}

    /** Ciò che il proprietario ha tolto non torna; ciò che è sparito da sé si rimette (S-PLA-08, S-PLA-16). */
    public function observe(CarbonImmutable $now): void
    {
        // Una playlist appena nata, anche con un aggiornamento, è di questo Plex: solo un nome diverso vuol dire che è cambiato.
        Playlist::query()->where('server', '')->update(['server' => $this->server]);
        $playlists = array_map(Playlist::of(...), self::WRITING_ORDER);

        if (array_any($playlists, fn (Playlist $playlist): bool => $playlist->server !== $this->server)) {
            $this->startOver($now);

            return;
        }

        $placed = LibraryAlbum::kept()->whereHas('placements.placedTracks', fn (Builder $track) => $track->whereNotNull('placed_as'))->count();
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

            if ($kind === PlaylistKind::AlbumsToDelete) {
                $this->letGoOfCondemned();
                $this->forgetDeleted();
            }
        }
    }

    /** Appena Lidarr ha cancellato dei dischi: escono da «Da cancellare», e il programma li dimentica (S-PLA-29). */
    public function removeDeleted(CarbonImmutable $now): void
    {
        if (Deletion::query()->whereNotNull('deleted_at')->exists()) {
            $this->writeOne(Playlist::of(PlaylistKind::AlbumsToDelete), $now);
            $this->forgetDeleted();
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
            $inPlex = $this->plex->tracksAround($album);

            if (! $album->tracksInPlex()->every(fn (LibraryTrack $track): bool => $track->isAmong($inPlex))) {
                $this->lookAgainAt([$album->id], $now);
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

    /** Un disco con la faccina triste esce dalle altre playlist, ma solo quando in «Da cancellare» c'è davvero (S-PLA-24). */
    private function letGoOfCondemned(): void
    {
        $there = Placement::query()->whereRelation('playlist', 'kind', PlaylistKind::AlbumsToDelete)->whereHas('album.deletion')
            ->whereHas('placedTracks', fn (Builder $track) => $track->whereNotNull('placed_as'));

        PlacedTrack::query()->where('is_wanted', true)->whereRelation('placement.playlist', 'kind', '!=', PlaylistKind::AlbumsToDelete)
            ->whereHas('placement', fn (Builder $placement) => $placement->whereIn('library_album_id', $there->select('library_album_id')))
            ->update(['is_wanted' => false]);
    }

    /** Finché un suo brano è ancora nella playlist il disco non si dimentica: se no quel brano non lo toglierebbe più nessuno. */
    private function forgetDeleted(): void
    {
        LibraryAlbum::query()->whereHas('deletion', fn (Builder $deletion) => $deletion->whereNotNull('deleted_at'))
            ->whereDoesntHave('placements.placedTracks', fn (Builder $track) => $track->whereNotNull('placed_as'))->delete();
    }

    /** @param array<int> $albums i loro numeri: di solito nessuno */
    private function lookAgainAt(array $albums, CarbonImmutable $now): void
    {
        if ($albums !== []) {
            $this->lookAgain(LibraryAlbum::query()->whereKey($albums), $now);
        }
    }

    /**
     * I loro numeri in Plex possono non valere più: al prossimo confronto si ricercano dai file.
     *
     * @param  Builder<LibraryAlbum>  $albums
     */
    private function lookAgain(Builder $albums, CarbonImmutable $now): void
    {
        $albums->has('placements')->whereNull('waiting_since')->whereIn('id', LibraryAlbum::kept()->select('id'))->update(['waiting_since' => $now->utc()]);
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
        $placed = $playlist->placedTracks()->with('track.album.deletion')->whereNotNull('placed_as')->get();

        if ($places === null) {
            // L'ha cancellata il proprietario, oppure Plex è tornato a una copia di prima che nascesse.
            $lost = array_fill_keys($placed->whereNull('track.album.deletion.started_at')->map(fn (PlacedTrack $placed): int => $placed->track->library_album_id)->all(), true);
            DB::transaction(function () use ($playlist, $lost, $now): void {
                $playlist->forget();
                $this->lookAgainAt(array_keys($lost), $now);
            });

            return $lost;
        }

        $missing = $placed->reject(fn (PlacedTrack $placed): bool => isset($places[$placed->placed_as]));
        $lost = [];

        foreach ($missing->groupBy('track.plex_album_id') as $albumId => $ofAlbum) {
            $inPlex = $this->plex->tracksOfAlbum((int) $albumId);
            $artist = $ofAlbum->first()?->track->plex_artist_id;

            // Plex può aver dato all'album un altro numero, e ai brani no: prima di dire che uno è sparito da «Da cancellare»,
            // invece che tolto, si guarda fra tutti quelli dell'artista (S-PLA-27).
            if ($playlist->kind === PlaylistKind::AlbumsToDelete && $artist !== null) {
                $inPlex += array_column(iterator_to_array($this->plex->tracksOf($artist), false), null, 'id');
            }

            $lost += DB::transaction(fn (): array => $this->explain($playlist->kind, $ofAlbum, $inPlex, $now));
        }

        return $lost;
    }

    /**
     * @param  Collection<int, PlacedTrack>  $missing
     * @param  array<int, PlexTrack>  $inPlex
     * @return array<int, true>
     */
    private function explain(PlaylistKind $kind, Collection $missing, array $inPlex, CarbonImmutable $now): array
    {
        $lost = [];

        foreach ($missing as $placed) {
            $track = $placed->track;
            $isNumberThere = $placed->placed_as === $track->plex_id && isset($inPlex[$track->plex_id]);
            $isItsFile = $track->isAmong($inPlex);

            // Con lo stesso numero e lo stesso file lo ha tolto il proprietario. Da «Da cancellare» basta il numero: a cercare i
            // file può cambiare, e il gesto si perderebbe. Nel dubbio il disco si tiene (S-PLA-27).
            $isTakenOut = $isNumberThere && ($isItsFile || $kind === PlaylistKind::AlbumsToDelete);

            // Lo ha cancellato Lidarr, perché glielo ha detto il programma: non è sparito da sé (S-PLA-29).
            if ($track->album->deletion?->started_at !== null && ! $isItsFile && ! $isTakenOut) {
                $placed->loseFile();

                continue;
            }

            // Lo stesso numero in un'altra cartella: Lidarr le ha cambiato nome, o ora è di un'altra musica. Lo si sa
            // quando si ritrovano i file: fino ad allora non si rimette, e l'album conta tra gli spariti una volta sola.
            if ($isNumberThere && ! $isTakenOut) {
                $this->doubts[] = $placed->id;
                $lost += $track->album->waiting_since === null ? [$track->library_album_id => true] : [];

                continue;
            }

            $lost += $isTakenOut ? [] : [$track->library_album_id => true];
            $placed->is_wanted = $placed->is_wanted && ! $isTakenOut;
            $placed->placed_as = null;
            $placed->save();
        }

        $this->lookAgainAt(array_keys($lost), $now);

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
        $this->lookAgainAt(array_diff_key($new, $places), $now);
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
