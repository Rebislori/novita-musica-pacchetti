<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

/** Perché Plex non si può usare: al proprietario si dicono cose diverse (S-PLA-10). */
enum PlexProblem
{
    case NoAnswer;
    case KeyRefused;
}
