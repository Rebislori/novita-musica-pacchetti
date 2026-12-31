<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Downloads\DeletedAlbum;
use App\Support\LocalClock;
use App\Support\Notices;
use App\Support\NoticeTopic;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/** Cosa si legge in cima alla lista su «Da cancellare»: quali dischi stanno per cancellarsi e quando, e cosa non va. */
final readonly class DeletionNotices
{
    /** @param Collection<int, Deletion> $deletions */
    private function __construct(private Collection $deletions, private CarbonImmutable $now, private bool $isPlexThere) {}

    /** Alla fine di ogni giro, anche se Plex o Lidarr non rispondono: ciò che si sa resta scritto. */
    public static function tell(CarbonImmutable $now, bool $isPlexThere): void
    {
        $notices = new self(Deletion::open()->get(), $now, $isPlexThere);
        Notices::tell(NoticeTopic::Deletions, $notices->problems());
        $notices->announce();
    }

    /** @return array<string, CarbonImmutable> */
    private function problems(): array
    {
        $problems = [];
        $bin = Eraser::binProblem();

        if ($bin !== null) {
            $problems[$bin] = $this->now;
        }

        $stuck = $this->deletions->whereNotNull('stuck_on')->whereNotNull('stuck_since')->sortBy('stuck_since')
            ->groupBy(fn (Deletion $deletion): string => $deletion->stuck_on?->isAboutMany() === true ? $deletion->stuck_on->value : (string) $deletion->id);

        foreach ($stuck as $deletions) {
            $problems += $this->explain($deletions);
        }

        foreach ([Verdicts::TOO_MANY => 'notices.too_many_faces', Verdicts::MISSED => 'notices.missed_faces'] as $kept => $text) {
            $albums = Cache::get($kept);

            if (is_int($albums)) {
                $problems[trans_choice($text, $albums)] = $this->now;
            }
        }

        $halfDeleted = Cache::get(Verdicts::HALF_DELETED);

        return $problems + array_fill_keys(array_filter(is_array($halfDeleted) ? $halfDeleted : [], is_string(...)), $this->now);
    }

    /**
     * @param  Collection<int, Deletion>  $stuck  fermi per lo stesso motivo, da più tempo in cima
     * @return array<string, CarbonImmutable> si dice dopo un giorno (S-PLA-28)
     */
    private function explain(Collection $stuck): array
    {
        $first = $stuck->first();

        if ($first?->stuck_on === null || $first->stuck_since === null) {
            return [];
        }

        $others = $stuck->where('stuck_since', '<=', $this->now->subDay())->skip(1)->count();
        $text = trans_choice('notices.deletion_stuck', $others, ['title' => $first->album->title, 'artist' => $first->album->artist, 'reason' => $first->stuck_on->reason()]);

        return [$text => $first->stuck_since->addDay()];
    }

    /** Un avviso solo, una riga per disco: prima il più vicino, in fondo quelli di cui il giorno non si sa (S-PLA-33). */
    private function announce(): void
    {
        $days = $this->days();
        $lines = $this->deletions->where('has_appeared', true)
            ->sortBy(fn (Deletion $deletion): string => $days[$deletion->id] ?? '9999')
            ->map(fn (Deletion $deletion): array => [
                __(isset($days[$deletion->id]) ? 'notices.deletion_on' : 'notices.deletion', ['title' => $deletion->album->title, 'artist' => $deletion->album->artist]),
                $days[$deletion->id] ?? null,
            ]);

        Notices::announce(trans_choice('notices.deletions', $lines->count()), array_values($lines->all()), trans_choice('notices.deletions_help', $lines->count()));
    }

    /**
     * Il giorno di ognuno, contando che più di tanti in un giorno non se ne cancellano (S-PLA-32). Di quelli che dovevano già
     * esserlo e sono fermi non si sa; di nessuno, se il cestino non va.
     *
     * @return array<int, string>
     */
    private function days(): array
    {
        if (Eraser::binProblem() !== null) {
            return [];
        }

        $today = $this->now->toDateString();
        $taken = [$today => DeletedAlbum::countOn($this->now)];
        $days = [];

        foreach ($this->deletions as $deletion) {
            $dueOn = $deletion->due_on;

            if ($dueOn === null || ($dueOn < $today && ($deletion->stuck_on !== null || ! $this->isPlexThere))) {
                // Uno rimasto a metà il suo posto di oggi lo occupa lo stesso.
                $taken[$today] += $deletion->started_at === null ? 0 : 1;

                continue;
            }

            $day = max($dueOn, $today);

            while (($taken[$day] ?? 0) >= Eraser::MOST_A_DAY) {
                $day = LocalClock::day($day)->addDay()->toDateString();
            }

            $taken[$day] = ($taken[$day] ?? 0) + 1;
            $days[$deletion->id] = $day;
        }

        return $days;
    }
}
