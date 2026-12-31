<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Gli avvisi in cima alla lista: il proprietario li vuole solo lì (Q-018). Ognuno
 * dice cosa non va e cosa fare; se è tutto a posto non si vede niente.
 */
final class Notices
{
    /** I lavori partono ogni minuto; un aggiornamento li ferma per pochi minuti, e non è un guasto. */
    private const int JOBS_SILENT_MINUTES = 10;

    /** Un aggiornamento occupa circa 100 MB, più la copia del database. */
    private const int MIN_FREE_BYTES = 500 * 1024 * 1024;

    private const string LAST_RUN = 'jobs.last_run';

    private const string ANNOUNCEMENT = 'notices.announcement';

    /** Lo chiama il giro dei lavori pianificati, ogni minuto (routes/console.php). */
    public static function recordJobsRun(): void
    {
        Cache::forever(self::LAST_RUN, LocalClock::now()->toIso8601String());
    }

    /**
     * Ciò che un modulo ha da dire adesso, al posto di quello che aveva detto prima.
     *
     * @param  array<string, CarbonImmutable>  $notices  il testo, e da quando si mostra
     */
    public static function tell(NoticeTopic $topic, array $notices): void
    {
        Cache::forever(self::cacheKey($topic), array_map(fn (CarbonImmutable $from): string => $from->toIso8601String(), $notices));
    }

    /**
     * L'unico avviso che non dice di un guasto, ma di ciò che sta per succedere (S-PLA-33). Senza righe non c'è.
     *
     * @param  list<array{string, string|null}>  $lines  ognuna con «:date» dove va il suo giorno, se si sa
     */
    public static function announce(string $title, array $lines, string $help): void
    {
        $lines === [] ? Cache::forget(self::ANNOUNCEMENT) : Cache::forever(self::ANNOUNCEMENT, ['title' => $title, 'lines' => $lines, 'help' => $help]);
    }

    /** @return array{title: string, lines: list<array{string, string|null}>, help: string}|null */
    public static function announcement(): ?array
    {
        /** @var array{title: string, lines: list<array{string, string|null}>, help: string}|null $told */
        $told = Cache::get(self::ANNOUNCEMENT);

        return $told;
    }

    /** @return list<string> */
    public static function current(CarbonImmutable $now, float $freeBytes): array
    {
        $lastRun = Cache::get(self::LAST_RUN);
        $jobsStopped = ! is_string($lastRun) || CarbonImmutable::parse($lastRun)->addMinutes(self::JOBS_SILENT_MINUTES)->isBefore($now);

        $told = array_merge(...array_map(self::toldBy(...), NoticeTopic::cases()));

        return array_keys(array_filter([
            __('notices.jobs_stopped') => $jobsStopped,
            __('notices.disk_low') => $freeBytes < self::MIN_FREE_BYTES,
            ...array_map(fn (string $from): bool => CarbonImmutable::parse($from)->lte($now), $told),
        ]));
    }

    /** @return array<string, string> */
    private static function toldBy(NoticeTopic $topic): array
    {
        /** @var array<string, string> $told */
        $told = Cache::get(self::cacheKey($topic), []);

        return $told;
    }

    private static function cacheKey(NoticeTopic $topic): string
    {
        return "notices.{$topic->value}";
    }
}
