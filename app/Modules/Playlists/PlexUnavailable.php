<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use RuntimeException;

/** Plex non si può usare adesso. Il messaggio va nel log: mai l'indirizzo, la chiave o ciò che ha risposto (S-PLA-13). */
final class PlexUnavailable extends RuntimeException
{
    public function __construct(public readonly PlexProblem $problem, string $reason)
    {
        parent::__construct($reason);
    }
}
