<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\AlbumStatus;
use App\Modules\Inbox\Inbox;
use App\Modules\Inbox\StatusNote;
use App\Support\LocalClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/** Da ciò che Lidarr dice di un album: lo fa cercare se tocca a lui, e ne scrive lo stato, nella Lista se è stato scelto. */
final readonly class Follower
{
    public function __construct(private Inbox $inbox, private Lidarr $lidarr) {}

    public function follow(FollowedAlbum $followed, LidarrAlbum $seen, ?QueuedAlbum $queued, ?DownloadEnd $end, CarbonImmutable $now): void
    {
        $followed->see($seen, $queued !== null, $end, $now);

        // Se si spegne tra la richiesta e il salvataggio la chiede di nuovo, e Lidarr scarta un comando uguale già in coda (S-DOW-02).
        if (! $seen->isWhole && $seen->isReady && $followed->needsSearch($now)) {
            $this->search($seen);
            $followed->asked_at = $now->utc();
        }

        $followed->save();
        [$status, $note, $noteOn] = $this->status($followed, $seen, $queued, $now);

        foreach ($followed->deliveries as $delivery) {
            $this->inbox->recordStatus($delivery->album, $status, $note, $noteOn, $followed->searches);
        }

        $followed->discographyAlbum?->record($status, $note);
    }

    /** Un errore su questo album solo vale come una ricerca persa: si richiede domani, e gli altri vanno avanti (S-DOW-12). */
    private function search(LidarrAlbum $album): void
    {
        try {
            $this->lidarr->search($album->id);
        } catch (AlbumRefused $refusal) {
            Log::warning(__('downloads.log_not_searched', ['title' => $album->title, 'reason' => $refusal->getMessage()]));
        }
    }

    /** @return array{AlbumStatus, StatusNote|null, CarbonImmutable|null} il primo che vale, nell'ordine di S-DOW-09 */
    private function status(FollowedAlbum $followed, LidarrAlbum $seen, ?QueuedAlbum $queued, CarbonImmutable $now): array
    {
        // La data della prossima ricerca, solo se deve ancora venire.
        $next = $followed->next_search_on > $now->toDateString() ? LocalClock::day($followed->next_search_on) : null;

        return match (true) {
            $seen->isWhole => [AlbumStatus::Downloaded, null, null],
            $queued !== null => [AlbumStatus::Downloading, $queued->isStalled ? StatusNote::Stalled : null, null],
            $followed->isStopped() => [AlbumStatus::NotFound, StatusNote::Stopped, null],
            // Il catalogo non ne dà ancora i brani: è come se non lo conoscesse (S-DOW-21).
            ! $seen->isReady && $followed->hasSettled($now) => [AlbumStatus::Pending, StatusNote::UnknownToLidarr, $now->addDay()],
            ! $followed->hasSearchesLeft() => [AlbumStatus::NotFound, $followed->ending === DownloadEnd::Failed ? StatusNote::Failed : null, null],
            $followed->searches > 0 => [AlbumStatus::Searching, StatusNote::Searched, $next],
            $next !== null => [AlbumStatus::Searching, StatusNote::Upcoming, $next],
            default => [AlbumStatus::Searching, null, null],
        };
    }
}
