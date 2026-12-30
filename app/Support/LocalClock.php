<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;

/**
 * L'ora in Italia, l'unico punto che la legge (regola 4.4). Nel database le
 * ore sono in UTC: tra mezzanotte e l'una (le due d'estate) il giorno UTC è
 * ancora quello prima.
 */
final class LocalClock
{
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(Config::string('app.display_timezone'));
    }

    /** L'inizio di un giorno italiano scritto «2026-12-29», com'è nel database. */
    public static function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, Config::string('app.display_timezone'));
    }
}
