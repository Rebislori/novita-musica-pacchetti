<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

/** Com'è finito un download che non è arrivato in libreria (S-DOW-27). */
enum DownloadEnd: string
{
    /** Da sé: si riprende a cercare. */
    case Failed = 'failed';

    /** Lo ha fermato il proprietario: resta fermo. */
    case Stopped = 'stopped';

    /** Non è più in coda e non si sa perché: vale come fermato, finché Lidarr non dice che è fallito. */
    case Vanished = 'vanished';
}
