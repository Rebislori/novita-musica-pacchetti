<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Da un gradino all'altro: cosa entra in «Album col cuore», e cosa esce da ogni playlist (S-PLA-04, S-PLA-05, S-PLA-17, S-PLA-21). */
final readonly class Promoter
{
    public function __construct(private Hearts $hearts) {}

    public function promote(CarbonImmutable $now): void
    {
        DB::transaction(function () use ($now): void {
            $this->takeHeartedAlbums($now);
            $this->takeAlbumsOfHeartedTracks();
            $this->letGo($now);
        });
    }

    /** Il cuore all'album vale per tutti e due i passi: se l'artista è già entrato, su questo album non c'è altro da decidere. */
    private function takeHeartedAlbums(CarbonImmutable $now): void
    {
        $entered = JudgedArtist::query()->where('has_entered', true)->pluck('artist_code');
        $playlist = Playlist::of(PlaylistKind::HeartedAlbums);
        $hearted = $this->hearts->albumsToPromote($now);
        $decided = [];

        foreach ($hearted as $album) {
            $isDecided = $entered->contains($album->artist_code);
            $placement = $playlist->admit($album);

            if ($placement->wasRecentlyCreated) {
                $placement->add($album->tracksInPlex());
            }

            if ($isDecided) {
                $decided[] = $album->id;
            }
        }

        $this->remove(PlaylistKind::Samples, fn (Builder $album) => $album->whereIntegerInRaw('id', $hearted->modelKeys()));
        $this->remove(PlaylistKind::HeartedAlbums, fn (Builder $album) => $album->whereIntegerInRaw('id', $decided));
    }

    private function takeAlbumsOfHeartedTracks(): void
    {
        $playlist = Playlist::of(PlaylistKind::HeartedAlbums);
        $albums = $this->hearts->albumsWithTracks()->whereNotIn('id', $playlist->placements()->select('library_album_id'));

        foreach ($albums->with('tracks')->orderBy('id')->get() as $album) {
            $playlist->admit($album)->addAlbum($album);
        }
    }

    private function letGo(CarbonImmutable $now): void
    {
        PlacedTrack::wantedIn(PlaylistKind::Samples)->whereIn('library_track_id', $this->hearts->onTracks()->select('id'))->update(['is_wanted' => false]);
        $this->remove(PlaylistKind::Samples, fn (Builder $album) => $album->whereNotIn('id', LibraryAlbum::stillNew($now)->select('id')));

        $artists = $this->hearts->albumsOfArtists()->whereIn('artist_code', JudgedArtist::toJudge()->select('artist_code'))->distinct()->pluck('artist_code');
        $this->remove(PlaylistKind::ArtistsToJudge, fn (Builder $album) => $album->whereIn('artist_code', $artists));
    }

    /** @param Closure(Builder<LibraryAlbum>): mixed $albums */
    private function remove(PlaylistKind $kind, Closure $albums): void
    {
        PlacedTrack::wantedIn($kind)->whereHas('placement.album', $albums)->update(['is_wanted' => false]);
    }
}
