<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Collection;

/** Cerca in Plex i file di Lidarr: prima tra gli ultimi arrivati, poi tra i brani dell'artista (S-PLA-02). */
final readonly class Finder
{
    public function __construct(private Plex $plex) {}

    /**
     * @param  Collection<int, LibraryAlbum>  $albums
     * @param  CarbonImmutable  $since  da quando possono essere arrivati in Plex
     * @param  array<int, list<string>>  $files  per ogni album i suoi file
     * @return array<int, array<string, PlexTrack>> per ogni album i file trovati, e il loro brano
     */
    public function find(Collection $albums, CarbonImmutable $since, array $files): array
    {
        $seen = $this->among($this->plex->recentTracks($since), array_merge(...$files));

        foreach ($albums->groupBy('artist_code') as $ofArtist) {
            $wanted = array_merge(...array_intersect_key($files, $ofArtist->keyBy('id')->all()));

            if (array_diff($wanted, array_keys($seen)) !== []) {
                $seen = $this->among($this->tracksBy($ofArtist), $wanted) + $seen;
            }
        }

        return array_map(fn (array $wanted): array => $this->choose(array_intersect_key($seen, array_flip($wanted))), $files);
    }

    /**
     * Tutti i brani di Plex che usano questi file, in ogni libreria e con i numeri che hanno adesso: anche le copie che
     * per le playlist non si seguono (S-PLA-28).
     *
     * @param  list<string>  $files
     * @return list<PlexTrack>
     */
    public function copies(LibraryAlbum $album, array $files): array
    {
        return array_merge(...array_values(array_map(array_values(...), $this->among($this->tracksBy($album->newCollection([$album])), $files))));
    }

    /**
     * @param  Collection<int, LibraryAlbum>  $albums  tutti dello stesso artista
     * @return Generator<PlexTrack>
     */
    private function tracksBy(Collection $albums): Generator
    {
        $album = $albums->firstOrFail();
        $known = LibraryTrack::query()->whereRelation('album', 'artist_code', $album->artist_code)->groupBy('plex_artist_id')->get('plex_artist_id')
            ->map(fn (LibraryTrack $track): int => $track->plex_artist_id);

        foreach (array_unique([...$known, ...$this->plex->artistsNamed($album->artist)]) as $artistId) {
            yield from $this->plex->tracksOf($artistId);
        }
    }

    /**
     * @param  iterable<PlexTrack>  $tracks
     * @param  list<string>  $files
     * @return array<string, array<int, PlexTrack>> per ogni file trovato i brani che lo usano: di solito uno
     */
    private function among(iterable $tracks, array $files): array
    {
        $byName = [];

        foreach ($files as $file) {
            $byName[basename($file)][] = $file;
        }

        $seen = [];

        foreach ($tracks as $track) {
            $file = $track->fileAmong($byName);

            if ($file !== null) {
                $seen[$file][$track->id] = $track;
            }
        }

        return $seen;
    }

    /**
     * Se due librerie di Plex hanno gli stessi file, vale l'album che ne ha di più.
     *
     * @param  array<string, array<int, PlexTrack>>  $seen
     * @return array<string, PlexTrack>
     */
    private function choose(array $seen): array
    {
        $howMany = array_count_values(array_map(fn (PlexTrack $track): int => $track->albumId, array_merge(...array_values($seen))));

        return array_map(function (array $tracks) use ($howMany): PlexTrack {
            usort($tracks, fn (PlexTrack $one, PlexTrack $other): int => [$howMany[$other->albumId], $one->id] <=> [$howMany[$one->albumId], $other->id]);

            return $tracks[0];
        }, $seen);
    }
}
