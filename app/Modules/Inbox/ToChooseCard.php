<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Support\Display;
use Carbon\CarbonImmutable;

/** Un album di «Da scegliere» come si vede: valori già pronti per la pagina (regola 11.5). */
final readonly class ToChooseCard
{
    /** Un voto più lungo di «3.5» vuole i segni più piccoli. */
    private const int SHORT_SCORE = 3;

    public int $id;

    public string $title;

    public string $artist;

    public string $genre;

    /** Vuoto se nessun sito ha dato un voto. */
    public string $score;

    public bool $hasLongScore;

    /** @var list<array{name: string, url: string, score: string}> */
    public array $sites;

    public bool $isDismissed;

    /** Al posto dell'album, dopo «No». */
    public string $dismissedNote;

    public bool $isChosen;

    public int $secondsToUndo;

    public function __construct(Album $album, CarbonImmutable $now)
    {
        $best = $album->bestScore();

        $this->id = $album->id;
        $this->title = $album->title;
        $this->artist = $album->artist;
        $this->genre = match (true) {
            $album->genre === null => __('inbox.no_genre'),
            $album->is_genre_guessed => __('inbox.guessed_genre', ['genre' => $album->genre]),
            default => $album->genre,
        };
        $this->score = $best === null ? '' : Display::score($best);
        $this->hasLongScore = strlen($this->score) > self::SHORT_SCORE;
        $this->sites = array_values($album->reviews->map(fn (Review $review): array => [
            'name' => $review->source,
            'url' => $review->url,
            'score' => $review->score === null ? __('inbox.no_score') : __('inbox.score', ['score' => Display::score($review->score)]),
        ])->all());
        $this->isDismissed = $album->is_dismissed;
        $this->dismissedNote = __('inbox.removed', ['title' => $album->title]).' '.__('inbox.removed_for_good');
        $this->isChosen = $album->chosen_at !== null;
        $this->secondsToUndo = $album->secondsToUndo($now);
    }
}
