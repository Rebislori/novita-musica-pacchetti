<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Un avviso di «Scelti»: cosa non va con Lidarr o con MusicBrainz, poi cosa succede e cosa fare. */
final readonly class ChosenNotice
{
    private function __construct(public string $problem, public DatedText $help) {}

    /**
     * Se Lidarr non si può leggere si dice solo quello: il resto dipende da lui.
     *
     * @param  Collection<int, Album>  $albums  quelli di «Scelti»
     * @return list<self>
     */
    public static function current(Collection $albums, Reading $lidarr, CarbonImmutable $now): array
    {
        if ($lidarr->isFailing()) {
            return [self::ofLidarr($lidarr, $now)];
        }

        $notices = [];
        $catalog = Reading::ofMusicBrainz();

        if ($catalog->isDownForADay($now)) {
            $since = Display::sinceDay($catalog->failing_since ?? $now, $now);
            $notices[] = new self(__('inbox.musicbrainz_failing', ['since' => $since]), new DatedText(__('inbox.choices_wait').' '.__('inbox.other_statuses_fine')));
        }

        foreach ($albums->where('note', StatusNote::Refusing) as $album) {
            $notices[] = new self(__('inbox.refusing', ['title' => $album->title]), new DatedText(__('inbox.refusing_help'), $album->note_on));
        }

        return $notices;
    }

    /** Cosa fare, di quando sono gli stati e cosa succede alle scelte (S-LIS-14, S-DOW-13, S-DOW-26). */
    private static function ofLidarr(Reading $lidarr, CarbonImmutable $now): self
    {
        $readAt = $lidarr->succeeded_at;
        $statuses = $readAt === null ? '' : __('inbox.statuses_of', ['when' => Display::of($readAt, $now)]);

        [$problem, $help] = match (true) {
            $lidarr->is_key_refused => [__('inbox.key_refused'), [__('inbox.key_refused_help'), $statuses, __('inbox.choices_wait_key')]],
            $lidarr->are_albums_gone => [__('inbox.albums_gone'), [$statuses, __('inbox.albums_gone_help')]],
            $readAt === null => [__('inbox.lidarr_failing'), [__('inbox.choices_wait')]],
            default => [__('inbox.lidarr_failing_since', ['since' => Display::since($readAt, $now)]), [__('inbox.statuses_old'), __('inbox.choices_wait')]],
        };

        return new self($problem, new DatedText(implode(' ', array_filter($help))));
    }
}
