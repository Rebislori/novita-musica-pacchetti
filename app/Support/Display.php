<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Config;

/**
 * Come si scrivono a schermo date e numeri, in un punto solo (regola 4.4).
 */
final class Display
{
    /** Per esempio «29-12-2026 06:30», in ora italiana qualunque sia il fuso di partenza. */
    public static function dateTime(CarbonInterface $moment): string
    {
        return $moment->toImmutable()->setTimezone(Config::string('app.display_timezone'))->format('d-m-Y H:i');
    }
}
