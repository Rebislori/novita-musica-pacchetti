<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Support\Display;
use App\Support\Installation;
use App\Support\LocalClock;
use App\Support\Notices;
use App\Support\Version;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;

/**
 * Le due parti della lista e i loro quattro gesti. Un gesto risponde con il solo
 * album com'è adesso, e public/js/inbox.js lo mette al posto di quello toccato:
 * la pagina aperta non si muove (S-LIS-10, S-LIS-15).
 */
final class InboxController
{
    public function toChoose(): View
    {
        $now = LocalClock::now();
        $sites = Reading::ofSites();
        $lastRead = $sites->max(fn (Reading $site): ?CarbonImmutable => $site->succeeded_at);
        [$failing, $fine] = $sites->partition(fn (Reading $site): bool => $site->isWorthTelling());

        return view('to_choose', $this->frame($now) + [
            'albums' => Album::toChoose($now)->map(fn (Album $album): ToChooseCard => new ToChooseCard($album, $now)),
            'sitesRead' => $lastRead === null ? __('inbox.sites_never_read') : __('inbox.sites_read', ['when' => Display::moment($lastRead, $now)]),
            'failingSites' => $failing->map(fn (Reading $site): string => __('inbox.site_failing', ['site' => $site->origin, 'since' => Display::sinceDay($site->failing_since ?? $now, $now)])),
            'hasFineSites' => $fine->isNotEmpty(),
        ]);
    }

    public function chosen(): View
    {
        $now = LocalClock::now();
        $lidarr = Reading::ofLidarr();
        $readAt = $lidarr->succeeded_at;

        return view('chosen', $this->frame($now) + [
            'albums' => Album::chosen()->map(fn (Album $album): ChosenRow => new ChosenRow($album)),
            'statusesRead' => $readAt === null ? __('inbox.statuses_never_read') : __('inbox.statuses_read', ['when' => Display::moment($readAt, $now)]),
            'lidarrFailing' => $readAt === null ? __('inbox.lidarr_failing') : __('inbox.lidarr_failing_since', ['since' => Display::since($readAt, $now)]),
            'isLidarrFailing' => $lidarr->isFailing(),
            'hasStatuses' => $readAt !== null,
        ]);
    }

    public function choose(Album $album): View
    {
        $album->choose(LocalClock::now());

        return $this->card($album);
    }

    public function undoChoice(Album $album): View
    {
        $album->undoChoice(LocalClock::now());

        return $this->card($album);
    }

    public function remove(Album $album): View
    {
        $album->remove();

        return $this->row($album);
    }

    public function restore(Album $album): View
    {
        $album->restore();

        return $this->row($album);
    }

    private function card(Album $album): View
    {
        return view('parts.to_choose_card', ['album' => new ToChooseCard($album, LocalClock::now())]);
    }

    private function row(Album $album): View
    {
        return view('parts.chosen_row', ['album' => new ChosenRow($album)]);
    }

    /** @return array<string, mixed> ciò che si legge in tutte e due le parti (layouts/inbox) */
    private function frame(CarbonImmutable $now): array
    {
        return [
            'notices' => Notices::current($now, (float) disk_free_space(storage_path())),
            'hasFakeData' => Installation::hasFakeData(),
            'version' => Version::label(),
        ];
    }
}
