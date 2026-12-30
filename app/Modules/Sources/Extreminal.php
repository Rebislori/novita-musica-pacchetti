<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Carbon\CarbonImmutable;
use Dom\Element;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Voto e genere stanno solo nel testo. Il feed ha gli ultimi 50 articoli, e
 * basta per ogni giorno; più indietro ci sono le pagine dell'archivio, dove il
 * testo si legge aprendo ogni recensione.
 */
final class Extreminal implements Source
{
    private const string NAME = 'Extreminal';

    private const string HOME = 'https://www.extreminal.com';

    private const string ARCHIVE = self::HOME.'/category/reviews/';

    private const int PAUSE_SECONDS = 2;

    /** Tra parentesi o senza, e a volte manca. «EP» davanti a «Review» resta nel titolo. */
    private const string REVIEW = '/\s*(?:\((?:Album )?Review\)|\b(?:Album )?Review)$/iu';

    /** «Tizio's Metal Reviews #24»: più album insieme (S-SIT-03). */
    private const string COLUMN = '/#\d+$/';

    /** In fondo al testo e da solo sulla riga: «9/10 dei brani» non è un voto (S-SIT-06). */
    private const string SCORE = '#^(\d+(?:[.,]\d+)?)\s*/\s*10$#';

    private const int SCORE_SCALE = 10;

    /** Dove finisce una riga del testo. */
    private const string LINE_BREAKS = '#<(?:br|/p|/div|/li|/h\d)\b[^>]*>#i';

    /** Un link ha dentro un indirizzo, non parole della recensione. */
    private const string LINKS = '#<a\b.*?</a>#is';

    /** «Country: Italy · Label: …»: una casa discografica può chiamarsi come un genere. «Info:» viene prima dei link. */
    private const string DETAILS = '/^(?:(?:country|label)\b.*:|info:$)/iu';

    public function name(): string
    {
        return self::NAME;
    }

    public function pages(CarbonImmutable $since): iterable
    {
        $web = new Web(self::PAUSE_SECONDS);
        $latest = Feed::articles($web->get(self::ARCHIVE.'feed/'), fn (FeedItem $item): ?FoundReview => self::review($item->title, $item->html));

        yield $latest;

        $known = array_column($latest, 'url');

        for ($page = 1; ; $page++) {
            $archive = $web->page($page === 1 ? self::ARCHIVE : self::ARCHIVE."page/{$page}/");
            $cards = array_values(iterator_to_array($archive->querySelectorAll('article.k-kart')));

            yield array_map(fn (Element $card): Article => self::fromArchive($card, $web, $since, $known), $cards);
        }
    }

    /** @param list<string> $known gli indirizzi già letti nel feed: qui sarebbero senza testo, quindi senza voto e genere */
    private static function fromArchive(Element $card, Web $web, CarbonImmutable $since, array $known): Article
    {
        $link = $card->querySelector('a.k-devam');
        $url = Article::address(self::HOME, $link?->getAttribute('href'));
        $title = ltrim(trim((string) $link?->querySelector('.gizli')?->textContent), ': ');
        $publishedAt = Article::moment((string) $card->querySelector('time')?->getAttribute('datetime'));
        $review = in_array($url, $known, true) ? null : self::review($title, '');

        if ($review !== null && $publishedAt >= $since) {
            $html = self::text($web, $url);
            $review = $html === null ? null : self::review($title, $html);
        }

        return new Article($url, $publishedAt, $review);
    }

    /** Vuoto se l'articolo non c'è più, o non è di questo sito: se fermasse la lettura, la fermerebbe ogni giorno nello stesso punto (S-SIT-14). */
    private static function text(Web $web, string $url): ?string
    {
        // Un sito manomesso potrebbe far aprire al programma gli apparecchi di casa.
        if (! str_starts_with($url, self::HOME.'/')) {
            return self::skip($url);
        }

        try {
            $text = $web->page($url)->querySelector('.yazi-icerik');
        } catch (SourceUnreadable $problem) {
            if (! $problem->isPageMissing) {
                throw $problem;
            }

            return self::skip($url);
        }

        // Una pagina di controllo, o un sito che ha cambiato forma: la recensione sembrerebbe senza voto (S-SIT-13).
        return $text === null ? throw new SourceUnreadable(__('sources.no_text')) : $text->innerHTML;
    }

    private static function skip(string $url): null
    {
        Log::warning(__('sources.review_rejected', ['source' => self::NAME]), ['link' => $url]);

        return null;
    }

    private static function review(string $title, string $html): ?FoundReview
    {
        $album = preg_match(self::COLUMN, $title) === 1 ? null : AlbumName::fromHeadline((string) preg_replace(self::REVIEW, '', $title));

        if ($album === null) {
            return null;
        }

        $lines = self::lines($html);
        $score = preg_match(self::SCORE, end($lines) ?: '', $found) === 1 ? Score::convert($found[1], self::SCORE_SCALE) : null;

        return new FoundReview($album, $score, Genres::fromText(implode("\n", $lines)), isGenreGuessed: true);
    }

    /** @return list<string> le righe della recensione, senza link e senza la scheda del disco */
    private static function lines(string $html): array
    {
        $text = html_entity_decode(strip_tags((string) preg_replace([self::LINKS, self::LINE_BREAKS], ['', "\n"], $html)), ENT_QUOTES | ENT_HTML5);
        $lines = array_filter(array_map(Str::squish(...), explode("\n", $text)), fn (string $line): bool => $line !== '' && preg_match(self::DETAILS, $line) !== 1);

        return array_values($lines);
    }
}
