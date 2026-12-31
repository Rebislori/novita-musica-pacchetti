<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Downloads\Discography;
use App\Modules\Downloads\Lidarr;
use App\Modules\Downloads\LidarrAlbum;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Il cuore a un album porta tutto l'artista in «Artisti da decidere», e fa scaricare i dischi che mancano (S-PLA-18, S-PLA-19). */
final readonly class Artists
{
    public function __construct(private Lidarr $lidarr, private Hearts $hearts) {}

    /**
     * Ogni artista una volta sola, qualunque cosa sia successo dopo (S-PLA-22).
     *
     * @return bool vero se ce n'è uno nuovo
     */
    public function judge(CarbonImmutable $now): bool
    {
        $new = $this->hearts->albumsOfNewArtists($now)->unique('artist_code');

        foreach ($new as $album) {
            $seen = $this->lidarr->find($album->lidarr_id, $album->catalog_code);
            // Se da Lidarr è sparito, l'artista entra con i dischi che si conoscono.
            $albums = $seen === null ? [] : $this->lidarr->albumsOf($seen->artistId);
            DB::transaction(fn () => $this->judgeOne($album->artist_code, $albums, $now));
        }

        return $new->isNotEmpty();
    }

    /** @param list<LidarrAlbum> $albums tutti i dischi dell'artista, anche quelli che mancano */
    private function judgeOne(string $artist, array $albums, CarbonImmutable $now): void
    {
        // Se il cuore l'artista ce l'ha già non c'è niente da decidere: mancano solo i dischi (S-PLA-21).
        $isDecided = $this->hearts->albumsOfArtists()->where('artist_code', $artist)->exists();
        JudgedArtist::query()->create(['artist_code' => $artist, 'has_entered' => ! $isDecided]);
        Discography::want(array_values(array_filter($albums, fn (LidarrAlbum $album): bool => $album->isMissing($now))));

        if (! $isDecided) {
            $this->bringIn($artist, array_filter($albums, fn (LidarrAlbum $album): bool => $album->hasFiles), $now);
        }
    }

    /** @param array<LidarrAlbum> $albums */
    private function bringIn(string $artist, array $albums, CarbonImmutable $now): void
    {
        foreach ($albums as $album) {
            LibraryAlbum::of($album)->save();
        }

        $playlist = Playlist::of(PlaylistKind::ArtistsToJudge);

        // Uno in «Da cancellare» resta lì: di lui il proprietario ha già deciso (S-PLA-25).
        foreach (LibraryAlbum::query()->where('artist_code', $artist)->doesntHave('deletion')->with('tracks')->get() as $album) {
            $playlist->admit($album)->addAlbum($album);
            // Anche di quelli già visti in Plex, magari mesi fa: da allora possono aver cambiato numero.
            $album->waiting_since ??= $now->utc();
            $album->save();
        }

        // Su di loro si decide lì: dalla playlist prima escono (S-PLA-21).
        PlacedTrack::wantedIn(PlaylistKind::HeartedAlbums)->whereRelation('placement.album', 'artist_code', $artist)->update(['is_wanted' => false]);
    }
}
