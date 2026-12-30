<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Closure;
use Dom\Element;
use Dom\XMLDocument;
use DOMException;
use Generator;

/** Il feed di un sito: l'elenco degli articoli fatto per i programmi. */
final class Feed
{
    /** Quelli che un documento XML non può contenere: un sito ne lascia uno in un articolo, e il feed intero non si leggerebbe. */
    private const string FORBIDDEN_CHARACTERS = '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

    /**
     * Una pagina dopo l'altra, sempre più indietro, come fanno i siti WordPress.
     *
     * @param  Closure(FeedItem): ?FoundReview  $review  la recensione che c'è in una voce, con le regole del sito
     * @return Generator<int, list<Article>>
     */
    public static function pages(Web $web, string $url, Closure $review): Generator
    {
        yield self::articles($web->get($url), $review);

        for ($page = 2; ; $page++) {
            yield self::articles($web->get("{$url}?paged={$page}"), $review);
        }
    }

    /**
     * @param  Closure(FeedItem): ?FoundReview  $review
     * @return list<Article>
     */
    public static function articles(string $body, Closure $review): array
    {
        return array_map(fn (FeedItem $item): Article => new Article($item->url, $item->publishedAt, $review($item)), self::items($body));
    }

    /** @return list<FeedItem> */
    private static function items(string $body): array
    {
        $clean = trim((string) preg_replace(self::FORBIDDEN_CHARACTERS, '', mb_scrub($body, 'UTF-8')));

        try {
            $feed = XMLDocument::createFromString($clean, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } catch (DOMException) {
            throw new SourceUnreadable(__('sources.not_a_feed'));
        }

        return array_map(self::item(...), array_values(iterator_to_array($feed->getElementsByTagName('item'))));
    }

    private static function item(Element $item): FeedItem
    {
        $fields = ['title' => [], 'link' => [], 'pubDate' => [], 'category' => [], 'content:encoded' => []];

        foreach ($item->childNodes as $field) {
            if ($field instanceof Element && isset($fields[$field->tagName])) {
                $fields[$field->tagName][] = trim((string) $field->textContent);
            }
        }

        return new FeedItem(
            $fields['title'][0] ?? '',
            $fields['link'][0] ?? '',
            Article::moment($fields['pubDate'][0] ?? ''),
            $fields['category'],
            $fields['content:encoded'][0] ?? '',
        );
    }
}
