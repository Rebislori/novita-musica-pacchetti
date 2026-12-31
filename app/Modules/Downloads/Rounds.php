<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\Inbox;
use App\Modules\Inbox\Reading;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * I giri avviati da routes/console.php: la lettura degli stati e le consegne. Finché Lidarr non è collegato non
 * fanno niente; se non si può usare lasciano tutto com'è, e lo dicono alla Lista (S-DOW-14, S-DOW-26).
 */
final readonly class Rounds
{
    public function __construct(private Inbox $inbox) {}

    public function read(CarbonImmutable $now): void
    {
        $this->run($now, function (Connection $connection) use ($now): void {
            $lidarr = new Lidarr($connection);
            $hasAlbums = new StatusReader($this->inbox, $lidarr, new Follower($this->inbox, $lidarr))->read($now);
            $this->inbox->recordReading(Reading::LIDARR, $hasAlbums, $now, areAlbumsGone: ! $hasAlbums);
        });
    }

    /** Se Lidarr non risponde si aspetta la prossima lettura: è lei che si accorge quando torna. */
    public function deliver(CarbonImmutable $now): void
    {
        if (! Reading::ofLidarr()->isUsable()) {
            return;
        }

        $this->run($now, function (Connection $connection) use ($now): void {
            $lidarr = new Lidarr($connection);
            $follower = new Follower($this->inbox, $lidarr);

            // I dischi che completano un artista vengono dopo gli album scelti (S-PLA-19).
            if (new Deliverer($this->inbox, $lidarr, new MusicBrainz($connection->contact), $follower)->deliver($now)) {
                new Discography($lidarr, $follower)->ask($now);
            }
        });
    }

    /** @param Closure(Connection): void $round */
    private function run(CarbonImmutable $now, Closure $round): void
    {
        $connection = Connection::saved();

        if ($connection === null) {
            return;
        }

        try {
            $round($connection);
        } catch (LidarrUnavailable $stop) {
            // Una riga quando smette, non una a ogni giro: coprirebbe gli altri errori.
            if (Reading::ofLidarr()->isUsable()) {
                Log::warning(__('downloads.log_unavailable', ['reason' => $stop->getMessage()]));
            }

            $this->inbox->recordReading(Reading::LIDARR, false, $now, isKeyRefused: $stop->problem === LidarrProblem::KeyRefused);
        }
    }
}
