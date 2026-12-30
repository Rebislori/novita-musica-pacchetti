<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

/** Un album nella coda di Lidarr. */
final readonly class QueuedAlbum
{
    /** Finito, ma non importato: guardarlo tocca al proprietario (S-DOW-09). */
    private const array NOT_IMPORTED = ['importBlocked', 'importPending', 'importFailed'];

    private const array TROUBLED = ['warning', 'error'];

    public function __construct(public LidarrAlbum $album, public bool $isStalled) {}

    /** «importPending» da solo è un'attesa di pochi secondi: è fermo se Lidarr dice anche che qualcosa non va. */
    public static function isStuck(string $state, string $status): bool
    {
        return in_array($state, self::NOT_IMPORTED, true) && in_array($status, self::TROUBLED, true);
    }
}
