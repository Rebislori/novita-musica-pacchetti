<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use Carbon\CarbonImmutable;

/**
 * Ciò che è successo in Lidarr da poco, album per album: dice com'è finito un download che non è più in coda (S-DOW-27).
 *
 * @phpstan-type Event array{albumId: int, eventType: string, date: string, data?: array{message?: string|null, reason?: string}}
 */
final readonly class History
{
    private const string GRABBED = 'grabbed';

    private const string FAILED = 'downloadFailed';

    private const string IGNORED = 'downloadIgnored';

    /** Un brano solo: il download può essere ancora a metà. */
    public const string TRACK_IMPORTED = 'trackFileImported';

    public const string DOWNLOAD_IMPORTED = 'downloadImported';

    /** Un file tolto dalla libreria, anche solo per metterne uno migliore. */
    public const string TRACK_DELETED = 'trackFileDeleted';

    /** Il motivo di un file cancellato perché qualcuno lo ha chiesto: il proprietario, o il programma. */
    public const string DELETED_ON_REQUEST = 'Manual';

    private const array IMPORTED = [self::TRACK_IMPORTED, self::DOWNLOAD_IMPORTED];

    /** Con queste parole Lidarr segna un download scartato dal proprietario, che per lui è «fallito» come gli altri. */
    private const string BY_HAND = 'Manually marked as failed';

    /** Un download appena preso entra in coda qualche secondo dopo: chi non c'è ancora non è stato tolto. */
    private const int MINUTES_TO_QUEUE = 2;

    /** @param array<int, Event> $last l'ultimo fatto che conta di ogni album, per numero */
    private function __construct(private array $last) {}

    /** @param iterable<Event> $events */
    public static function from(iterable $events): self
    {
        $last = [];

        foreach ($events as $event) {
            $counts = in_array($event['eventType'], [self::GRABBED, self::FAILED, self::IGNORED, ...self::IMPORTED], true);

            // Le date di Lidarr sono tutte scritte uguali, in UTC: si confrontano come testo.
            if ($counts && $event['date'] >= ($last[$event['albumId']]['date'] ?? '')) {
                $last[$event['albumId']] = $event;
            }
        }

        return new self($last);
    }

    /** @return list<int> gli album arrivati in libreria */
    public function imported(): array
    {
        return array_keys(array_filter($this->last, fn (array $event): bool => in_array($event['eventType'], self::IMPORTED, true)));
    }

    /** Di un album che in coda non c'è e intero non è. Niente se non è finito niente, o se è presto per dirlo. */
    public function endOf(int $id, FollowedAlbum $followed, CarbonImmutable $now): ?DownloadEnd
    {
        $event = $this->last[$id] ?? null;

        // Ciò che è successo prima della consegna non conta: il proprietario lo ha scelto dopo.
        $isOld = $event === null || $followed->created_at === null || CarbonImmutable::parse($event['date'])->lt($followed->created_at);

        // Nessuno dice com'è finito, nemmeno se ne è arrivato un pezzo: se era in coda, di solito lo ha tolto.
        if ($isOld || $event['eventType'] === self::TRACK_IMPORTED) {
            return $followed->is_queued ? DownloadEnd::Vanished : null;
        }

        return match ($event['eventType']) {
            self::FAILED => ($event['data']['message'] ?? '') === self::BY_HAND ? DownloadEnd::Stopped : DownloadEnd::Failed,
            self::IGNORED => DownloadEnd::Stopped,
            // Preso, e poi più niente: di solito lo ha tolto dalla coda.
            self::GRABBED => CarbonImmutable::parse($event['date'])->addMinutes(self::MINUTES_TO_QUEUE)->lte($now) ? DownloadEnd::Vanished : null,
            // Importato, ma ne manca un pezzo: serve un altro download.
            default => DownloadEnd::Failed,
        };
    }
}
