<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Il programma è stato fermo, o è tornato a una copia di prima: non sa più cosa ha fatto intanto il proprietario, quindi i
 * giorni ripartono, e le faccine di allora non contano (S-PLA-31).
 */
final class Absence
{
    /** Più di due giri. */
    private const int HOURS = 2;

    /** L'ultimo giro è scritto nel database e anche qui: tornando a una copia di prima torna indietro solo il database. */
    private const string CHECKED = 'playlists.checked';

    /** A ogni giro, prima di tutto: anche se poi Plex non risponde il programma non era fermo. */
    public static function check(CarbonImmutable $now): void
    {
        $playlist = Playlist::of(PlaylistKind::AlbumsToDelete);
        $remembered = Cache::get(self::CHECKED);
        $isRestored = is_string($remembered) && ($playlist->checked_at === null || $playlist->checked_at->lt(CarbonImmutable::parse($remembered)));

        if ($isRestored || $playlist->checked_at?->lt($now->subHours(self::HOURS)) === true) {
            $playlist->restarted_at = $now->utc();
            Deletion::restart();
        }

        $playlist->checked_at = $now->utc();
        $playlist->save();
        // Dopo il database: se si spegne nel mezzo, al giro dopo non sembra una copia di prima.
        Cache::forever(self::CHECKED, $now->toIso8601String());
    }
}
