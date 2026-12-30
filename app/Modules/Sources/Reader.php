<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use App\Modules\Inbox\Inbox;
use App\Modules\Inbox\IncomingReview;
use App\Modules\Inbox\InvalidReview;
use App\Support\LocalClock;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Un tentativo di lettura di un sito: raccoglie le recensioni, le consegna alla lista e le dice com'è andata. */
final readonly class Reader
{
    /** Un anno di Angry Metal Guy sono circa 70 pagine. Oltre, il sito dà sempre le stesse cambiando gli indirizzi. */
    private const int MAX_PAGES = 200;

    public function __construct(private Inbox $inbox) {}

    public function read(Source $source, DailyReading $reading): void
    {
        $succeeded = $this->succeeds($source, $reading);

        DB::transaction(function () use ($source, $reading, $succeeded): void {
            $succeeded ? $reading->succeed() : $reading->fail();

            if ($reading->isOver()) {
                $this->inbox->recordReading($source->name(), $succeeded, LocalClock::now());
            }
        });
    }

    private function succeeds(Source $source, DailyReading $reading): bool
    {
        if (! $reading->begin(LocalClock::now())) {
            $this->logProblem($source, __('sources.interrupted'));

            return false;
        }

        try {
            return $this->attempt($source, $reading->since(), $reading->monthAgo());
        } catch (Throwable $error) {
            // Un errore nostro: conta come un tentativo andato male, e gli altri siti si leggono lo stesso (S-SIT-12).
            report($error);

            return false;
        }
    }

    /** Se il sito si ferma a metà, le recensioni già lette entrano lo stesso (S-SIT-13). */
    private function attempt(Source $source, CarbonImmutable $since, CarbonImmutable $monthAgo): bool
    {
        $articles = [];
        $problem = null;

        try {
            foreach ($this->reviews($source, $since, $monthAgo) as $article) {
                $articles[] = $article;
            }
        } catch (SourceUnreadable $stop) {
            $problem = $stop;
        }

        if ($this->haveLostScores($articles)) {
            $problem = new SourceUnreadable(__('sources.no_scores'));
            $articles = [];
        }

        $this->deliver($source->name(), array_filter($articles, fn (Article $article): bool => $article->publishedAt >= $since));

        if ($problem !== null) {
            $this->logProblem($source, $problem->getMessage());
        }

        return $problem === null;
    }

    private function logProblem(Source $source, string $reason): void
    {
        Log::warning(__('sources.attempt_failed', ['source' => $source->name(), 'reason' => $reason]));
    }

    /**
     * Le recensioni delle pagine lette, comprese quelle più vecchie di $since. Ci si ferma quando la pagina
     * arriva a quel giorno; se non se n'è riconosciuta nessuna, si cerca fino a un mese indietro (S-SIT-13).
     *
     * @return Generator<int, Article>
     */
    private function reviews(Source $source, CarbonImmutable $since, CarbonImmutable $monthAgo): Generator
    {
        $hasReviews = false;
        $before = [];

        foreach ($source->pages($since) as $number => $page) {
            $urls = array_column($page, 'url');
            $lastDay = array_last(array_filter(array_column($page, 'publishedAt')));

            // Vuota, senza date, la stessa di prima, o troppe: andando avanti non si arriverebbe mai in fondo.
            if ($lastDay === null || $urls === $before || $number >= self::MAX_PAGES) {
                throw new SourceUnreadable(__('sources.no_articles'));
            }

            foreach ($page as $article) {
                if ($article->review !== null) {
                    $hasReviews = true;
                    yield $article;
                }
            }

            if ($lastDay < ($hasReviews ? $since : $since->min($monthAgo))) {
                break;
            }

            $before = $urls;
        }

        if (! $hasReviews) {
            throw new SourceUnreadable(__('sources.no_reviews'));
        }
    }

    /**
     * Un sito che dà sempre il voto non lo mostra più in nessuna recensione: gli album con un voto basso
     * entrerebbero tutti come «senza voto» (S-SIT-17).
     *
     * @param  list<Article>  $articles
     */
    private function haveLostScores(array $articles): bool
    {
        $scored = array_filter($articles, fn (Article $article): bool => $article->review?->shouldHaveScore === true);

        return $scored !== [] && array_all($scored, fn (Article $article): bool => $article->review?->score === null);
    }

    /** @param array<int, Article> $articles */
    private function deliver(string $source, array $articles): void
    {
        foreach ($this->onePerAlbum($articles) as $url => $review) {
            try {
                $this->inbox->receive(new IncomingReview(
                    $source, $review->album->artist, $review->album->title, $url, $review->score, $review->genre, $review->isGenreGuessed,
                ), LocalClock::now());
            } catch (InvalidReview) {
                // Una recensione storta non ferma le altre (S-SIT-14).
                Log::warning(__('sources.review_rejected', ['source' => $source]), ['link' => $url]);
            }
        }
    }

    /**
     * Di più articoli sullo stesso album vale l'ultimo uscito con un voto o, se nessuno ha il voto, l'ultimo
     * uscito: se no un album uscirebbe e rientrerebbe ogni mattina (S-SIT-15).
     *
     * @param  array<int, Article>  $articles
     * @return array<string, FoundReview> per indirizzo
     */
    private function onePerAlbum(array $articles): array
    {
        usort($articles, fn (Article $one, Article $other): int => $other->publishedAt <=> $one->publishedAt);
        $kept = [];

        foreach ($articles as $article) {
            $key = (string) $article->review?->album->key();

            if (! isset($kept[$key]) || ($kept[$key]->review?->score === null && $article->review?->score !== null)) {
                $kept[$key] = $article;
            }
        }

        return array_filter(array_column($kept, 'review', 'url'));
    }
}
