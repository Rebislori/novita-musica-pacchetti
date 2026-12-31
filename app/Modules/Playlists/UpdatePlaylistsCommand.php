<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Support\LocalClock;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\LockTimeoutException;
use Illuminate\Filesystem\LockableFile;

/**
 * Fa un giro delle playlist, se è ora e se Plex è collegato. La lancia ogni minuto
 * server/systemd/novita-musica-playlist.service, separata dagli altri lavori: con Plex lento un giro dura minuti.
 */
final class UpdatePlaylistsCommand extends Command
{
    protected $signature = 'playlists:update';

    protected $description = 'Aggiorna le playlist in Plex, se è ora';

    public function handle(): int
    {
        // Mai due giri insieme; il blocco si scioglie da solo se il programma si spegne a metà (S-PLA-10).
        $lock = new LockableFile(storage_path('framework/playlists.lock'), 'c+');

        try {
            $lock->getExclusiveLock();
        } catch (LockTimeoutException) {
            return self::SUCCESS;
        }

        $connection = PlexConnection::saved();
        $now = LocalClock::now();

        if ($connection !== null && Round::isDue($now)) {
            new Round($connection)->run($now);
        }

        $lock->close();

        return self::SUCCESS;
    }
}
