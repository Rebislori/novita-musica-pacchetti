<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Carbon\CarbonImmutable;

/** Non dà voti; il genere sta tra le etichette. */
final class LastRites implements Source
{
    private const string FEED = 'https://yourlastrites.com/category/reviews/feed/';

    private const int PAUSE_SECONDS = 20;

    private const string REVIEW = '/\s+Review$/u';

    public function name(): string
    {
        return 'Last Rites';
    }

    public function pages(CarbonImmutable $since): iterable
    {
        return Feed::pages(new Web(self::PAUSE_SECONDS), self::FEED, self::review(...));
    }

    private static function review(FeedItem $item): ?FoundReview
    {
        $album = preg_match(self::REVIEW, $item->title) === 1 ? AlbumName::fromHeadline((string) preg_replace(self::REVIEW, '', $item->title)) : null;

        return $album === null ? null : new FoundReview($album, genre: Genres::fromTags($item->tags, $album));
    }
}
