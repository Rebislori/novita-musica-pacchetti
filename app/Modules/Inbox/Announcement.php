<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Support\LocalClock;
use App\Support\Notices;

/** L'avviso su ciò che sta per succedere, con ogni riga e la sua data già pronte per la pagina (S-PLA-33). */
final readonly class Announcement
{
    /** @param list<DatedText> $lines */
    private function __construct(public string $title, public array $lines, public string $help) {}

    public static function current(): ?self
    {
        $told = Notices::announcement();

        return $told === null ? null : new self(
            $told['title'],
            array_map(fn (array $line): DatedText => new DatedText($line[0], $line[1] === null ? null : LocalClock::day($line[1])), $told['lines']),
            $told['help'],
        );
    }
}
