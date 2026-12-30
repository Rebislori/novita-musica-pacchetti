<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Carbon\CarbonImmutable;

/** Una voce di un feed, com'è scritta. */
final readonly class FeedItem
{
    /** @param list<string> $tags */
    public function __construct(
        public string $title,
        public string $url,
        public ?CarbonImmutable $publishedAt,
        public array $tags,
        public string $html,
    ) {}
}
