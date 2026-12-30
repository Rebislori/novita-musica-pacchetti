<?php

declare(strict_types=1);

namespace App\Modules\Sources;

/** I voti dei siti, portati sulla scala da 0 a 5 (S-SIT-05). */
final class Score
{
    private const int SCALE = 5;

    /** «4.5» o «4,5»; vuoto se è fuori scala (S-SIT-06). */
    public static function convert(string $written, int $scale = self::SCALE): ?float
    {
        $score = (float) str_replace(',', '.', $written);

        return $score > $scale ? null : $score * self::SCALE / $scale;
    }
}
