<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

/** Perché un disco di «Da cancellare» non si può cancellare adesso (S-PLA-28). */
enum Obstacle: string
{
    /** Plex non ne vede tutti i brani, o non li prende nella playlist. */
    case Incomplete = 'incomplete';

    /** Plex e Lidarr non hanno gli stessi file. */
    case DifferentFiles = 'different_files';

    /** È nella coda di Lidarr: ne arriva una versione migliore. */
    case Queued = 'queued';

    case LidarrSilent = 'lidarr_silent';

    /** In Lidarr l'album non c'è più: a cancellarne i file non può pensarci lui. */
    case Gone = 'gone';

    /** Lidarr risponde, ma i file sono ancora lì. */
    case NotDeleted = 'not_deleted';

    /** Quando capita è di tanti dischi insieme, e il rimedio è uno: basta un avviso per tutti. Per gli altri si guarda quel disco. */
    public function isAboutMany(): bool
    {
        return in_array($this, [self::Incomplete, self::LidarrSilent], true);
    }

    /** Cosa si legge nell'avviso, e nel log. */
    public function reason(): string
    {
        return match ($this) {
            self::Incomplete => __('notices.stuck_incomplete'),
            self::DifferentFiles => __('notices.stuck_different_files'),
            self::Queued => __('notices.stuck_queued'),
            self::LidarrSilent => __('notices.stuck_lidarr_silent'),
            self::Gone => __('notices.stuck_gone'),
            self::NotDeleted => __('notices.stuck_not_deleted'),
        };
    }
}
