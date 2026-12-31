<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tutti i cuori che ci sono adesso in Plex, messi con Symfonium o da Plex: i numeri di brani, album e artisti. Quelli messi
 * prima di collegare Plex non portano avanti niente (S-PLA-23). Un album in attesa non va avanti: i suoi numeri possono non
 * valere più, e il cuore essere di un altro.
 */
final readonly class Hearts
{
    /** @var list<int> i brani con un cuore messo da quando Plex è collegato */
    private array $newTracks;

    /** @var list<int> */
    private array $newAlbums;

    /**
     * Di ogni cuore, quando è stato messo: 0 se non si sa.
     *
     * @param  array<int, int>  $tracks
     * @param  array<int, int>  $albums
     * @param  array<int, int>  $artists
     */
    private function __construct(private array $tracks, private array $albums, private array $artists, private SadFaces $faces, CarbonImmutable $connectedAt)
    {
        // Di un cuore senza data non si sa niente: vale come vecchio, perché uno nuovo fa scaricare dischi.
        $isNew = fn (int $at): bool => $at >= $connectedAt->getTimestamp();
        $this->newTracks = array_keys(array_filter($tracks, $isNew));
        $this->newAlbums = array_keys(array_filter($albums, $isNew));
    }

    /** @param CarbonImmutable $connectedAt da quando Plex è collegato */
    public static function in(Plex $plex, CarbonImmutable $connectedAt, SadFaces $faces): self
    {
        return new self($plex->heartedTracks(), $plex->heartedAlbums(), $plex->heartedArtists(), $faces, $connectedAt);
    }

    /** @return list<int> tutti i brani col cuore, di qualunque giorno sia */
    public function tracks(): array
    {
        return array_keys($this->tracks);
    }

    /** L'ultimo cuore a un suo brano, all'album o all'artista, in secondi dal 1970; zero se non ce n'è. */
    public function lastOn(LibraryAlbum $album): int
    {
        $tracks = $album->tracksInPlex();

        return $this->lastAmong($tracks->keyBy('plex_id')->all(), $tracks->keyBy('plex_album_id')->all(), $tracks->keyBy('plex_artist_id')->all());
    }

    /** @param list<PlexTrack> $tracks l'ultimo cuore a uno di questi, al loro album o al loro artista, come sono in Plex adesso */
    public function lastAround(array $tracks): int
    {
        return $this->lastAmong(array_column($tracks, null, 'id'), array_column($tracks, null, 'albumId'), array_column($tracks, null, 'artistId'));
    }

    /**
     * Contano solo le chiavi: i numeri in Plex.
     *
     * @param  array<array-key, mixed>  $tracks
     * @param  array<array-key, mixed>  $albums
     * @param  array<array-key, mixed>  $artists
     */
    private function lastAmong(array $tracks, array $albums, array $artists): int
    {
        $found = [
            ...array_intersect_key($this->tracks, $tracks),
            ...array_intersect_key($this->albums, $albums),
            ...array_intersect_key($this->artists, $artists),
        ];

        // Di uno non si sa quando: nel dubbio è l'ultimo gesto, perché un cuore salva il disco (S-PLA-25).
        return in_array(0, $found, true) ? PHP_INT_MAX : max([0, ...$found]);
    }

    /** @return Collection<int, LibraryAlbum> gli album col cuore tra quelli su cui il proprietario sta decidendo (S-PLA-18) */
    public function albumsToPromote(CarbonImmutable $now): Collection
    {
        if ($this->newTracks === [] && $this->newAlbums === []) {
            return new Collection;
        }

        return LibraryAlbum::everIn(PlaylistKind::HeartedAlbums)
            ->union(LibraryAlbum::stillNew($now))
            ->with('tracks', 'placements', 'deletion')->orderBy('id')->get()->whereNull('waiting_since')
            ->filter($this->isOnAlbum(...))->filter($this->isLastGesture(...));
    }

    /** @return Collection<int, LibraryAlbum> tra quelli, gli album di artisti che non sono ancora mai entrati (S-PLA-22) */
    public function albumsOfNewArtists(CarbonImmutable $now): Collection
    {
        return $this->albumsToPromote($now)->whereNotIn('artist_code', JudgedArtist::query()->pluck('artist_code')->push(LibraryAlbum::VARIOUS_ARTISTS));
    }

    /** @return Collection<int, LibraryAlbum> gli album che un cuore sta per spostare: dopo, non ci sono più */
    public function albumsAboutToMove(CarbonImmutable $now): Collection
    {
        $entered = LibraryAlbum::everIn(PlaylistKind::HeartedAlbums)->pluck('id');

        return $this->albumsToPromote($now)->whereNotIn('id', $entered)->merge($this->albumsWithTracks())
            ->merge($this->albumsOfNewArtists($now));
    }

    /** @return Collection<int, LibraryAlbum> quelli di «Novità» con un brano che ha preso il cuore, e in «Album col cuore» mai entrati (S-PLA-05, S-PLA-06) */
    public function albumsWithTracks(): Collection
    {
        if ($this->newTracks === []) {
            return new Collection;
        }

        return LibraryAlbum::everIn(PlaylistKind::Samples)->whereNull('waiting_since')
            ->whereNotIn('id', LibraryAlbum::everIn(PlaylistKind::HeartedAlbums)->select('id'))
            ->whereHas('tracks', fn (Builder $track) => $track->whereIntegerInRaw('plex_id', $this->newTracks))
            ->with('tracks', 'placements', 'deletion')->orderBy('id')->get()->filter($this->isLastGesture(...));
    }

    /** @return Builder<LibraryAlbum> quelli di artisti con il cuore, di qualunque giorno sia (S-PLA-21) */
    public function albumsOfArtists(): Builder
    {
        return LibraryAlbum::query()->whereNull('waiting_since')
            ->whereHas('tracks', fn (Builder $track) => $track->whereIntegerInRaw('plex_artist_id', array_keys($this->artists)));
    }

    /** Il cuore all'album, o a tutti i suoi brani; se ne ha uno solo, quello non basta (S-PLA-18). */
    private function isOnAlbum(LibraryAlbum $album): bool
    {
        $tracks = $album->tracksInPlex();

        if ($tracks->whereIn('plex_album_id', $this->newAlbums)->isNotEmpty()) {
            return true;
        }

        return $tracks->count() > 1 && $tracks->whereNotIn('plex_id', $this->tracks())->isEmpty() && $tracks->whereIn('plex_id', $this->newTracks)->isNotEmpty();
    }

    /** Dopo il cuore non c'è una faccina triste, e il disco non è stato salvato in un altro modo: se no non porta avanti niente (S-PLA-25, S-PLA-27). */
    private function isLastGesture(LibraryAlbum $album): bool
    {
        return $album->deletion === null && $this->lastOn($album) >= max($this->faces->lastOn($album), $album->gestures_spent_at?->getTimestamp() ?? 0);
    }
}
