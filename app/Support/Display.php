<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Config;

/**
 * Come si scrivono a schermo date e numeri, in un punto solo (regola 4.4). Le
 * ore sono sempre quelle italiane, qualunque sia il fuso di partenza.
 */
final class Display
{
    /** Quanti decimali si vedono di un voto; chi lo salva lo arrotonda agli stessi. */
    public const int SCORE_DECIMALS = 2;

    /** Per esempio «29-12-2026 06:30». */
    public static function dateTime(CarbonInterface $moment): string
    {
        return self::inItaly($moment)->format('d-m-Y H:i');
    }

    /** Un giorno senza ora, per esempio «29-12-2026». */
    public static function date(CarbonInterface $day): string
    {
        return $day->format('d-m-Y');
    }

    /** Quando è successo: «oggi alle 6:00», «ieri alle 6:00», «il 26-12-2026 alle 6:00». */
    public static function moment(CarbonInterface $moment, CarbonImmutable $now): string
    {
        return self::relative($moment, $now, __('dates.today'), __('dates.yesterday'), __('dates.before'));
    }

    /** Da quando dura, con l'ora: «dalle 14:20», «da ieri alle 14:20», «dal 26-12-2026 alle 14:20». */
    public static function since(CarbonInterface $moment, CarbonImmutable $now): string
    {
        return self::relative($moment, $now, __('dates.since_time'), __('dates.since_yesterday_time'), __('dates.since_before_time'));
    }

    /** Di quando è: «di oggi alle 14:20», «di ieri alle 14:20», «del 26-12-2026 alle 14:20». */
    public static function of(CarbonInterface $moment, CarbonImmutable $now): string
    {
        return self::relative($moment, $now, __('dates.of_today'), __('dates.of_yesterday'), __('dates.of_before'));
    }

    /** Da che giorno dura: «da oggi», «da ieri», «dal 26-12-2026». */
    public static function sinceDay(CarbonInterface $moment, CarbonImmutable $now): string
    {
        return self::relative($moment, $now, __('dates.since_today'), __('dates.since_yesterday'), __('dates.since_before'));
    }

    /** Con il punto e senza zeri in fondo: «3.5», «4», «4.25». */
    public static function score(float $score): string
    {
        return (string) round($score, self::SCORE_DECIMALS);
    }

    /** Un testo per oggi, uno per ieri e uno per prima, con :date e :time. */
    private static function relative(CarbonInterface $moment, CarbonImmutable $now, string $today, string $yesterday, string $before): string
    {
        $local = self::inItaly($moment);
        $localNow = self::inItaly($now);
        $text = match (true) {
            $local->isSameDay($localNow) => $today,
            $local->isSameDay($localNow->subDay()) => $yesterday,
            default => $before,
        };

        return strtr($text, [':date' => self::date($local), ':time' => $local->format('G:i')]);
    }

    private static function inItaly(CarbonInterface $moment): CarbonImmutable
    {
        return $moment->toImmutable()->setTimezone(Config::string('app.display_timezone'));
    }
}
