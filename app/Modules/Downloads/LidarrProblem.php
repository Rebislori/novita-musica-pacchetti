<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

/** Perché Lidarr non si può usare: al proprietario si dicono cose diverse (S-DOW-14, S-DOW-17, S-DOW-26). */
enum LidarrProblem
{
    case NoAnswer;
    case KeyRefused;
    case NotLidarr;
}
