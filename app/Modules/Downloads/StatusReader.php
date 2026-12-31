<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\AlbumStatus;
use App\Modules\Inbox\Inbox;
use App\Modules\Inbox\Reading;
use App\Modules\Inbox\StatusNote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/** La lettura degli stati: cosa fa Lidarr degli album consegnati (S-DOW-09, S-DOW-11). */
final readonly class StatusReader
{
    /** Quanto si rilegge della storia già letta: un fatto troppo fresco si giudica alla lettura dopo. */
    private const int MINUTES_READ_AGAIN = 15;

    /** Più indietro non si va: dopo un mese di silenzio la storia di Lidarr non starebbe in memoria. */
    private const int MAX_DAYS = 7;

    public function __construct(private Inbox $inbox, private Lidarr $lidarr, private Follower $follower) {}

    /** @return bool falso se Lidarr risponde ma non ha più nessuno degli album da seguire (S-DOW-13) */
    public function read(CarbonImmutable $now): bool
    {
        $this->lidarr->check();
        $waiting = Delivery::withoutLidarr();

        if ($waiting->isEmpty() && FollowedAlbum::toRead()->isEmpty()) {
            return true;
        }

        // Prima la coda, poi il resto: al contrario, un album importato nel mezzo sembrerebbe tolto dalla coda.
        $queue = $this->lidarr->queue();
        $history = $this->lidarr->history($this->since($now));
        $this->recognise($waiting, $queue, $history, $now);

        return $this->readAll(FollowedAlbum::toRead(), $queue, $history, $now);
    }

    private function since(CarbonImmutable $now): CarbonImmutable
    {
        return (Reading::ofLidarr()->succeeded_at ?? $now)->subMinutes(self::MINUTES_READ_AGAIN)->max($now->subDays(self::MAX_DAYS));
    }

    /**
     * Un album che aspettavamo e che è arrivato da Lidarr, per esempio aggiunto a mano: da qui si segue (S-DOW-25).
     *
     * @param  Collection<int, Delivery>  $waiting
     * @param  array<int, QueuedAlbum>  $queue
     */
    private function recognise(Collection $waiting, array $queue, History $history, CarbonImmutable $now): void
    {
        if ($waiting->isEmpty()) {
            return;
        }

        $arrived = array_map(fn (QueuedAlbum $queued): LidarrAlbum => $queued->album, $queue);

        foreach (array_diff($history->imported(), array_keys($queue)) as $id) {
            $arrived[$id] = $this->lidarr->album($id);
        }

        foreach (array_filter($arrived) as $album) {
            $delivery = $waiting->first(fn (Delivery $delivery): bool => $delivery->album->isNamed($album->artist, $album->title));
            $delivery?->complete(FollowedAlbum::of($album, $now, $now));
        }
    }

    /**
     * @param  Collection<int, FollowedAlbum>  $followed
     * @param  array<int, QueuedAlbum>  $queue
     */
    private function readAll(Collection $followed, array $queue, History $history, CarbonImmutable $now): bool
    {
        $seen = $followed->map($this->find(...));

        // Uno può averlo tolto il proprietario; tutti insieme no: è successo qualcosa a Lidarr. I dischi che completano un
        // artista invece spariscono insieme, se il proprietario lo toglie da Lidarr: quelli non contano (S-PLA-19).
        $chosen = $followed->filter(fn (FollowedAlbum $one): bool => $one->deliveries->isNotEmpty());

        if ($chosen->count() > 1 && $seen->filter()->isEmpty()) {
            return false;
        }

        foreach ($followed as $order => $one) {
            $album = $seen[$order];

            if ($album === null) {
                $this->lose($one);
            } else {
                $this->follower->follow($one, $album, $queue[$album->id] ?? null, $history->endOf($album->id, $one, $now), $now);
            }
        }

        return true;
    }

    private function find(FollowedAlbum $followed): ?LidarrAlbum
    {
        $album = $this->lidarr->album($followed->lidarr_id);

        return $album !== null && $followed->isSame($album) ? $album : $this->lidarr->albumByCode($followed->catalog_code);
    }

    /** Non si rimette e non si cerca più. La consegna resta, senza album: se torna a mano si riconosce dal nome. */
    private function lose(FollowedAlbum $followed): void
    {
        foreach ($followed->deliveries as $delivery) {
            $this->inbox->recordStatus($delivery->album, AlbumStatus::NotFound, StatusNote::Gone);
        }

        $followed->discographyAlbum?->record(AlbumStatus::NotFound);

        $followed->delete();
    }
}
