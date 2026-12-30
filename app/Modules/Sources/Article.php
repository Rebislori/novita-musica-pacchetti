<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use DateTimeZone;

/** Un articolo di un sito. Quelli che non sono la recensione di un album ci sono lo stesso, senza recensione (S-SIT-03). */
final readonly class Article
{
    public function __construct(public string $url, public ?CarbonImmutable $publishedAt, public ?FoundReview $review) {}

    /** Il link com'è scritto nella pagina, intero o senza il sito davanti. Vuoto se manca: la lista lo rifiuta (S-SIT-14). */
    public static function address(string $home, ?string $link): string
    {
        return str_starts_with((string) $link, '/') ? $home.$link : (string) $link;
    }

    /**
     * Vuoto se il sito non scrive la data, o la scrive in un modo che non si capisce: l'articolo non entra (S-SIT-02).
     *
     * @param  DateTimeZone|null  $timezone  di una data che non dice il suo fuso
     */
    public static function moment(string $written, ?DateTimeZone $timezone = null): ?CarbonImmutable
    {
        // Senza una cifra non è una data: per Carbon un testo vuoto vale «adesso».
        if (preg_match('/\d/', $written) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($written, $timezone);
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
