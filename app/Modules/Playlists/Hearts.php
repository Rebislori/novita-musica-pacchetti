<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tutti i cuori che ci sono adesso in Plex, messi con Symfonium o da Plex: i numeri di brani, album e artisti. Quelli messi
 * prima di collegare Plex non portano avanti niente (S-PLA-23). Un album in attesa si salta: i suoi numeri possono non
 * valere più, e il cuore essere di un altro.
 */
final readonly class Hearts
{
    /**
     * @param  list<int>  $tracks
     * @param  list<int>  $newTracks  quelli messi da quando Plex è collegato
     * @param  list<int>  $newAlbums
     * @param  list<int>  $artists
     */
    private function __construct(public array $tracks, private array $newTracks, private array $newAlbums, private array $artists) {}

    /** @param CarbonImmutable $connectedAt da quando Plex è collegato */
    public static function in(Plex $plex, CarbonImmutable $connectedAt): self
    {
        // Di un cuore senza data non si sa niente: vale come vecchio, perché uno nuovo fa scaricare dischi.
        $isNew = fn (int $at): bool => $at >= $connectedAt->getTimestamp();
        $tracks = $plex->heartedTracks();

        return new self(
            array_keys($tracks),
            array_keys(array_filter($tracks, $isNew)),
            array_keys(array_filter($plex->heartedAlbums(), $isNew)),
            array_keys($plex->heartedArtists()),
        );
    }

    /** @return Collection<int, LibraryAlbum> gli album col cuore tra quelli su cui il proprietario sta decidendo (S-PLA-18) */
    public function albumsToPromote(CarbonImmutable $now): Collection
    {
        return LibraryAlbum::everIn(PlaylistKind::HeartedAlbums)
            ->union(LibraryAlbum::stillNew($now))
            ->with('tracks')->orderBy('id')->get()->whereNull('waiting_since')->filter($this->isOnAlbum(...));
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

        return $this->albumsToPromote($now)->merge($this->albumsWithTracks()->with('tracks')->get())->whereNotIn('id', $entered)
            ->merge($this->albumsOfNewArtists($now));
    }

    /** @return Builder<LibraryTrack> i brani con il cuore, di qualunque giorno sia (S-PLA-17) */
    public function onTracks(): Builder
    {
        return LibraryTrack::query()->whereIntegerInRaw('plex_id', $this->tracks)->whereRelation('album', 'waiting_since', null);
    }

    /** @return Builder<LibraryAlbum> quelli di «Novità» con un brano che ha preso il cuore (S-PLA-05) */
    public function albumsWithTracks(): Builder
    {
        return LibraryAlbum::everIn(PlaylistKind::Samples)->whereNull('waiting_since')
            ->whereHas('tracks', fn (Builder $track) => $track->whereIntegerInRaw('plex_id', $this->newTracks));
    }

    /** @return Builder<LibraryAlbum> quelli di artisti con il cuore, di qualunque giorno sia (S-PLA-21) */
    public function albumsOfArtists(): Builder
    {
        return LibraryAlbum::query()->whereNull('waiting_since')
            ->whereHas('tracks', fn (Builder $track) => $track->whereIntegerInRaw('plex_artist_id', $this->artists));
    }

    /** Il cuore all'album, o a tutti i suoi brani; se ne ha uno solo, quello non basta (S-PLA-18). */
    private function isOnAlbum(LibraryAlbum $album): bool
    {
        $tracks = $album->tracksInPlex();

        if ($tracks->whereIn('plex_album_id', $this->newAlbums)->isNotEmpty()) {
            return true;
        }

        return $tracks->count() > 1 && $tracks->whereNotIn('plex_id', $this->tracks)->isEmpty() && $tracks->whereIn('plex_id', $this->newTracks)->isNotEmpty();
    }
}
