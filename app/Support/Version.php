<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;

/**
 * Quale versione è installata. Il nome lo scrive scripts/pacchetto.sh nel file
 * VERSIONE, «20261229-065355-aafebf0»: giorno e ora UTC del commit, e il suo codice.
 */
final class Version
{
    private const string FORMAT = '/^(\d{8}-\d{6})-([0-9a-f]{7})$/';

    public static function id(): string
    {
        return Config::string('app.version');
    }

    public static function label(): string
    {
        if (preg_match(self::FORMAT, self::id(), $parts) !== 1) {
            return __('home.version_unknown', ['id' => self::id()]);
        }

        $committed = CarbonImmutable::createFromFormat('Ymd-His', $parts[1], 'UTC');

        return __('home.version', ['commit' => $parts[2], 'date' => $committed === null ? '' : Display::dateTime($committed)]);
    }
}
