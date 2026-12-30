<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Support\Display;
use Carbon\CarbonInterface;

/** Una frase con dentro una data che non deve andare a capo: i pezzi già pronti per parts/dated_text. */
final readonly class DatedText
{
    public string $before;

    public string $date;

    public string $after;

    /** @param string $text con «:date» dove va la data, se ce n'è una */
    public function __construct(string $text, ?CarbonInterface $on = null)
    {
        [$this->before, $this->after] = [...explode(':date', $text), ''];
        $this->date = $on === null || ! str_contains($text, ':date') ? '' : Display::date($on);
    }
}
