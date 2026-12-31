<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use Carbon\CarbonImmutable;

/**
 * Quando un album è arrivato: il primo download con cui Lidarr lo ha messo in libreria tutto (S-PLA-01).
 *
 * @phpstan-import-type Event from History
 */
final class Arrival
{
    /** Nello stesso secondo Lidarr prima toglie i file vecchi, poi mette quelli nuovi, e alla fine dice che ha finito. */
    private const array ORDER = [History::TRACK_DELETED => 0, History::TRACK_IMPORTED => 1, History::DOWNLOAD_IMPORTED => 2];

    /**
     * Si rifà il conto dei file dall'inizio: se ne toglie uno che non aveva scaricato lui, l'album c'era già; lo stesso
     * se tutti insieme non li ha mai scaricati. Quando un album è stato cancellato apposta si ricomincia: se torna, è nuovo
     * (S-PLA-29).
     *
     * @param  list<Event>  $events  tutta la storia dell'album
     * @param  int  $tracks  quanti brani ha
     */
    public static function of(array $events, int $tracks): ?CarbonImmutable
    {
        $events = array_filter($events, fn (array $event): bool => isset(self::ORDER[$event['eventType']]));
        usort($events, fn (array $one, array $other): int => [$one['date'], self::ORDER[$one['eventType']]] <=> [$other['date'], self::ORDER[$other['eventType']]]);
        [$files, $arrivedAt, $wasThere] = [0, null, false];

        foreach ($events as $event) {
            $files += match ($event['eventType']) {
                History::TRACK_IMPORTED => 1,
                History::TRACK_DELETED => -1,
                default => 0,
            };

            if ($files <= 0 && ($event['data']['reason'] ?? '') === History::DELETED_ON_REQUEST) {
                [$files, $arrivedAt, $wasThere] = [0, null, false];
            } elseif ($files < 0) {
                $wasThere = true;
            } elseif ($event['eventType'] === History::DOWNLOAD_IMPORTED && $files >= $tracks && ! $wasThere) {
                $arrivedAt ??= CarbonImmutable::parse($event['date']);
            }
        }

        return $arrivedAt;
    }
}
