<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\AlbumStatus;
use App\Modules\Inbox\Inbox;
use App\Modules\Inbox\Reading;
use App\Modules\Inbox\StatusNote;
use App\Support\LocalClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Le consegne: riconosce ogni album scelto su MusicBrainz e lo dà a Lidarr, una volta sola (da S-DOW-01 a S-DOW-08). */
final readonly class Deliverer
{
    /** Dopo, non si comincia un altro album: passa al prossimo giro, e intanto gli stati si leggono. */
    private const int MAX_SECONDS = 40;

    public function __construct(private Inbox $inbox, private Lidarr $lidarr, private MusicBrainz $musicBrainz, private Follower $follower) {}

    /** Quando il catalogo non risponde il giro finisce lì, e riprova quello dopo (S-DOW-24). */
    public function deliver(CarbonImmutable $now): void
    {
        $deadline = $now->addSeconds(self::MAX_SECONDS);

        try {
            while (LocalClock::now()->lt($deadline) && ($delivery = Delivery::next($now)) !== null) {
                $this->attempt($delivery, $now);
                $this->inbox->recordReading(Reading::MUSICBRAINZ, true, $now);
            }
        } catch (CatalogUnavailable) {
            $this->inbox->recordReading(Reading::MUSICBRAINZ, false, $now);
        }
    }

    /** Un album che dà errore non ferma gli altri; Lidarr spento o il catalogo giù sì (S-DOW-14, S-DOW-24). */
    private function attempt(Delivery $delivery, CarbonImmutable $now): void
    {
        try {
            $this->deliverOne($delivery, $now);
        } catch (LidarrUnavailable|CatalogUnavailable $stop) {
            throw $stop;
        } catch (EntryUnavailable $fault) {
            // Lo stesso errore vale per un album solo o per tutti: è un rifiuto solo se per il resto il catalogo va.
            if (! $this->lidarr->isCatalogUp()) {
                throw new CatalogUnavailable;
            }

            $this->refuse($delivery, $fault->getMessage(), $now);
        } catch (AlbumRefused $refusal) {
            $this->refuse($delivery, $refusal->getMessage(), $now);
        } catch (Throwable $error) {
            // Può valere per tutti gli album: contato come rifiuto, dopo sette giorni li perderebbe.
            Log::error(__('downloads.log_unexpected', ['title' => $delivery->album->title]));
            report($error);
            $delivery->postpone($now);
        }
    }

    private function deliverOne(Delivery $delivery, CarbonImmutable $now): void
    {
        $album = $delivery->album;
        $code = $this->musicBrainz->find($album, $now);

        if (! $album->isStillChosen()) {
            return;
        }

        if ($code === null) {
            $this->inbox->recordStatus($album, AlbumStatus::Pending, StatusNote::Unrecognised, $delivery->recheckNextMonth($now));

            return;
        }

        $followed = FollowedAlbum::withCode($code);

        if ($followed === null) {
            $this->give($delivery, $code, $now);
        } else {
            $this->join($delivery, $followed);
        }
    }

    private function give(Delivery $delivery, string $code, CarbonImmutable $now): void
    {
        $album = $delivery->album;
        // Prima la coda, poi l'album: se finisce nel mezzo, l'album è già intero.
        $queue = $this->lidarr->queue();
        $found = $this->lidarr->lookUp($code);

        // Ogni domanda può durare mezzo minuto, e intanto può averlo annullato o tolto: si guarda di nuovo, appena prima di darlo (S-LIS-20, S-DOW-05).
        if (! $album->isStillChosen()) {
            return;
        }

        $seen = $found === null ? null : $this->handOver($found);

        if ($seen === null) {
            $this->inbox->recordStatus($album, AlbumStatus::Pending, StatusNote::UnknownToLidarr, $delivery->recheckTomorrow($now));

            return;
        }

        $followed = FollowedAlbum::of($seen, $album->chosen_at ?? $now, $now);
        $delivery->complete($followed);
        // Lidarr lo ha: se la ricerca qui sotto non parte, non si deve più leggere che non è arrivato (S-DOW-28).
        $this->inbox->recordStatus($album, AlbumStatus::Searching);
        $this->follower->follow($followed->load('deliveries.album'), $seen, $queue[$seen->id] ?? null, null, $now);
    }

    /** Nel catalogo è lo stesso di un altro già consegnato: ne prende lo stato, e al resto pensano le letture (S-DOW-02, S-DOW-27). */
    private function join(Delivery $delivery, FollowedAlbum $followed): void
    {
        $twin = $followed->deliveries->first()?->album;
        $delivery->complete($followed);

        if ($twin !== null) {
            $this->inbox->recordStatus($delivery->album, $twin->status ?? AlbumStatus::Searching, $twin->note, $twin->note_on, $twin->searches);
        }
    }

    /** L'album in Lidarr, aggiunto se non c'era; niente se dalla sua libreria è appena sparito. */
    private function handOver(LidarrAlbum $found): ?LidarrAlbum
    {
        if ($found->id === 0) {
            return $this->add($found);
        }

        $seen = $this->lidarr->album($found->id);

        if ($seen === null || $seen->isMonitored || $seen->isWhole) {
            return $seen;
        }

        $this->lidarr->monitor($seen->id);

        return $this->lidarr->album($seen->id);
    }

    /** Se la risposta si perde, l'album può essere arrivato lo stesso: allora adesso è in libreria (S-DOW-02). */
    private function add(LidarrAlbum $album): LidarrAlbum
    {
        try {
            return $this->lidarr->add($album);
        } catch (EntryUnavailable $error) {
            $id = $this->lidarr->lookUp($album->code)->id ?? 0;

            return ($id === 0 ? null : $this->lidarr->album($id)) ?? throw $error;
        }
    }

    private function refuse(Delivery $delivery, string $reason, CarbonImmutable $now): void
    {
        $album = $delivery->album;
        Log::warning(__('downloads.log_refused', ['title' => $album->title, 'reason' => $reason]));

        // Insieme: con solo la prima delle due, dopo l'ultimo rifiuto resterebbe «In ricerca» per sempre.
        DB::transaction(function () use ($delivery, $album, $now): void {
            $until = $delivery->refuse($now);

            match (true) {
                $until === null => $this->inbox->recordStatus($album, AlbumStatus::NotFound, StatusNote::Refused),
                $delivery->isRefusalWorthTelling() => $this->inbox->recordStatus($album, AlbumStatus::Searching, StatusNote::Refusing, $until),
                default => $this->inbox->recordStatus($album, AlbumStatus::Searching, StatusNote::Undelivered),
            };
        });
    }
}
