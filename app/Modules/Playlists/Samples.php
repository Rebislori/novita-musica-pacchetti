<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Illuminate\Database\Eloquent\Collection;

/** Quali brani di un album vanno in «Novità» (S-PLA-03). */
final class Samples
{
    private const int HOW_MANY = 2;

    /**
     * A caso, ma sempre gli stessi per lo stesso album: anche se il programma riparte da una copia vecchia.
     *
     * @param  Collection<int, LibraryTrack>  $tracks  senza quelli che hanno già il cuore
     * @return Collection<int, LibraryTrack>
     */
    public static function choose(LibraryAlbum $album, Collection $tracks): Collection
    {
        return $tracks->sortBy(fn (LibraryTrack $track): array => [
            $track->isShort(), hash('xxh3', "{$album->catalog_code} {$track->disc} {$track->number} {$track->title}"),
        ])->take(self::HOW_MANY);
    }
}
