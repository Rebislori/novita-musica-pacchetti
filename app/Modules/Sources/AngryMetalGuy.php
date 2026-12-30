<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Carbon\CarbonImmutable;

/** Voto e genere stanno tra le etichette dell'articolo. */
final class AngryMetalGuy implements Source
{
    private const string FEED = 'https://www.angrymetalguy.com/feed/';

    private const int PAUSE_SECONDS = 2;

    private const string REVIEW = '/\s+Review$/u';

    /** Gli album dell'anno che il sito consiglia, senza voto (S-SIT-09). */
    private const string MISSED = '/\s*\[Things You Might Have Missed[^\]]*\]$/iu';

    /** «4.0». Un anno, o una banda che si chiama come un numero, non ha il punto. */
    private const string SCORE_TAG = '/^\d+\.\d$/';

    public function name(): string
    {
        return 'Angry Metal Guy';
    }

    public function pages(CarbonImmutable $since): iterable
    {
        return Feed::pages(new Web(self::PAUSE_SECONDS), self::FEED, self::review(...));
    }

    private static function review(FeedItem $item): ?FoundReview
    {
        $isMissed = preg_match(self::MISSED, $item->title) === 1;
        $ending = $isMissed ? self::MISSED : self::REVIEW;
        $album = preg_match($ending, $item->title) === 1 ? AlbumName::fromHeadline((string) preg_replace($ending, '', $item->title)) : null;

        return $album === null ? null : new FoundReview(
            $album,
            $isMissed ? null : self::score($item->tags),
            Genres::fromTags($item->tags, $album),
            shouldHaveScore: ! $isMissed,
        );
    }

    /**
     * Il voto con cui il sito classifica la recensione; se sono due, il più alto (S-SIT-05).
     *
     * @param  list<string>  $tags
     */
    private static function score(array $tags): ?float
    {
        $scores = [];

        foreach ($tags as $tag) {
            $score = preg_match(self::SCORE_TAG, $tag) === 1 ? Score::convert($tag) : null;

            if ($score !== null) {
                $scores[] = $score;
            }
        }

        return $scores === [] ? null : max($scores);
    }
}
