<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Inbox\Album;
use Illuminate\Database\Eloquent\Collection;

/** Quando i file di un album cambiano, quale brano nuovo è quale di prima (S-PLA-09). */
final class TrackPairs
{
    /**
     * Prima chi è di sicuro lo stesso, poi chi ha lo stesso file, poi chi ha lo stesso titolo.
     *
     * @param  Collection<int, LibraryTrack>  $known  i brani di prima
     * @param  array<string, PlexTrack>  $tracks  quelli di adesso, con il loro file
     * @return array<string, LibraryTrack> per ogni file il brano di prima; manca se è un brano nuovo
     */
    public static function between(Collection $known, array $tracks): array
    {
        $ways = [
            fn (LibraryTrack $old, PlexTrack $new): bool => $old->plex_id === $new->id,
            fn (LibraryTrack $old, PlexTrack $new, string $path): bool => $old->path === $path,
            fn (LibraryTrack $old, PlexTrack $new): bool => self::haveSameTitle($old, $new) && [$old->disc, $old->number] === [$new->disc, $new->number],
            fn (LibraryTrack $old, PlexTrack $new): bool => self::haveSameTitle($old, $new),
        ];
        $pairs = [];

        foreach ($ways as $isSame) {
            foreach (array_diff_key($tracks, $pairs) as $path => $track) {
                $old = $known->first(fn (LibraryTrack $old): bool => ! in_array($old, $pairs, true) && $isSame($old, $track, $path));

                if ($old !== null) {
                    $pairs[$path] = $old;
                }
            }
        }

        return $pairs;
    }

    private static function haveSameTitle(LibraryTrack $old, PlexTrack $new): bool
    {
        return Album::key($old->title) === Album::key($new->title);
    }
}
