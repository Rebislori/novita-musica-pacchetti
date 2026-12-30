<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use RuntimeException;

/** Lidarr non si può usare adesso. Il messaggio va nel log: mai l'indirizzo, la chiave o ciò che ha risposto (S-DOW-18). */
final class LidarrUnavailable extends RuntimeException
{
    public function __construct(public readonly LidarrProblem $problem, string $reason)
    {
        parent::__construct($reason);
    }
}
