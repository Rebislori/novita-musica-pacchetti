<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Support\Installation;
use App\Support\LocalClock;
use Illuminate\Console\Command;

/**
 * Collega Plex dalla console del container, con un codice da scrivere sul telefono: la chiave non si copia e non si vede
 * (S-PLA-11). La lancia «novita-musica plex» (server/novita-musica.sh).
 */
final class ConnectCommand extends Command
{
    protected $signature = 'playlists:connect';

    protected $description = 'Collega Plex, o rifà il collegamento';

    public function handle(): int
    {
        if (Installation::hasFakeData()) {
            return $this->refuse(__('playlists.fake_data'));
        }

        // Un file rovinato non impedisce di rifarlo: l'errore resta nel log.
        $saved = rescue(PlexConnection::saved(...));

        if ($saved !== null) {
            $this->info(__('playlists.already_connected'));
        }

        $account = PlexAccount::ask();

        if ($account === null) {
            return $this->refuse(__('playlists.no_account'));
        }

        $this->show($account->code);

        return $account->waitForOwner() ? $this->tryAndSave($account, $saved) : $this->refuse(__('playlists.code_unused'));
    }

    private function show(string $code): void
    {
        $this->line(__('playlists.which_account'));
        $this->info(__('playlists.code', ['code' => $code]));
        $this->line(__('playlists.waiting'));
    }

    private function tryAndSave(PlexAccount $account, ?PlexConnection $saved): int
    {
        $connection = $account->findPlex($saved, LocalClock::now());

        if ($connection === null) {
            $account->leave();

            return $this->refuse(__('playlists.no_plex'));
        }

        $connection->save();
        Round::hurry();
        $this->info(__('playlists.connected'));

        return self::SUCCESS;
    }

    private function refuse(string $reason): int
    {
        $this->error($reason.' '.__('playlists.unchanged'));

        return self::FAILURE;
    }
}
