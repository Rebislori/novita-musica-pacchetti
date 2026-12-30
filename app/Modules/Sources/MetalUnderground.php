<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Carbon\CarbonImmutable;
use Dom\Element;

/**
 * Non ha un feed: si legge la tabella delle recensioni, una riga per album, con
 * il voto e senza genere. Ne mostra 50, più di due anni: basta la prima pagina.
 */
final class MetalUnderground implements Source
{
    private const string HOME = 'https://www.metalunderground.com';

    private const string TABLE = self::HOME.'/reviews/type/all/';

    private const int PAUSE_SECONDS = 10;

    /**
     * Il sito non manda il certificato intermedio, e senza quello non si può controllare che sia lui. Qui ci
     * sono i due che Let's Encrypt alterna; valgono solo per questo sito, insieme a quelli del sistema.
     */
    private const string CERTIFICATES = __DIR__.'/lets-encrypt.pem';

    /** «Artista», «Album (CD)», chi scrive, il voto: dopo la data. */
    private const int COLUMNS = 5;

    /** CD, EP, demo e vinili, non libri né video (S-SIT-03). */
    private const string ALBUM = '#^(.+) \((?:CD|EP|Demo|Vinyl)(?:/(?:CD|EP|Demo|Vinyl))*\)$#iu';

    private const string SCORE = '/^Rated (\d+(?:\.\d+)?) out of 5\b/';

    public function name(): string
    {
        return 'Metal Underground';
    }

    public function pages(CarbonImmutable $since): iterable
    {
        $page = new Web(self::PAUSE_SECONDS, self::CERTIFICATES)->page(self::TABLE);
        $articles = [];

        foreach ($page->querySelectorAll('tbody tr') as $row) {
            $cells = array_values(iterator_to_array($row->querySelectorAll('td')));

            if (count($cells) === self::COLUMNS) {
                $articles[] = self::article($cells, $since);
            }
        }

        yield $articles;
    }

    /** @param non-empty-list<Element> $cells */
    private static function article(array $cells, CarbonImmutable $since): Article
    {
        [$date, $artist, $title, , $score] = $cells;
        // Il giorno, scritto all'americana e senza ora: vale come giorno italiano.
        $day = (string) preg_replace('#^(\d+)/(\d+)/(\d{4})$#', '$3-$1-$2', trim((string) $date->textContent));

        return new Article(
            Article::address(self::HOME, $title->querySelector('a')?->getAttribute('href')),
            Article::moment($day, $since->timezone),
            self::review(trim((string) $artist->textContent), trim((string) $title->textContent), (string) $score->querySelector('img')?->getAttribute('alt')),
        );
    }

    private static function review(string $artist, string $title, string $score): ?FoundReview
    {
        if ($artist === '' || preg_match(self::ALBUM, $title, $album) !== 1) {
            return null;
        }

        return new FoundReview(
            new AlbumName($artist, $album[1]),
            preg_match(self::SCORE, $score, $rated) === 1 ? Score::convert($rated[1]) : null,
            shouldHaveScore: true,
        );
    }
}
