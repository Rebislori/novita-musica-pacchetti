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

    /** Lo chiama il giro dei lavori pianificati, ogni minuto (routes/console.php). */
    public static function recordJobsRun(): void
    {
        Cache::forever(self::LAST_RUN, LocalClock::now()->toIso8601String());
    }

    /** @return list<string> */
    public static function current(CarbonImmutable $now, float $freeBytes): array
    {
        $lastRun = Cache::get(self::LAST_RUN);
        $jobsStopped = ! is_string($lastRun) || CarbonImmutable::parse($lastRun)->addMinutes(self::JOBS_SILENT_MINUTES)->isBefore($now);

        return array_keys(array_filter([
            __('notices.jobs_stopped') => $jobsStopped,
            __('notices.disk_low') => $freeBytes < self::MIN_FREE_BYTES,
        ]));
    }
}
