<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Support\Display;
use Illuminate\Support\Str;

/**
 * Una recensione letta da un sito, prima di entrare nella lista. Se esiste è
 * completa: senza artista, titolo o link si rifiuta (S-LIS-19).
 */
final readonly class IncomingReview
{
    private const int MAX_SCORE = 5;

    public string $artist;

    public string $title;

    public ?string $genre;

    /** Il genere viene dal testo della recensione e può essere sbagliato: si vede con «circa» (S-SIT-08). */
    public bool $isGenreGuessed;

    /** Con i soli decimali che si vedono a schermo: 3.499 non può leggersi «3.5» e valere meno. */
    public ?float $score;

    public function __construct(public string $source, string $artist, string $title, public string $url, ?float $score, ?string $genre = null, bool $isGenreGuessed = false)
    {
        $this->artist = self::readable($artist);
        $this->title = self::readable($title);
        $this->genre = self::readable((string) $genre) ?: null;
        $this->isGenreGuessed = $isGenreGuessed && $this->genre !== null;
        $this->score = $score === null ? null : round($score, Display::SCORE_DECIMALS);

        // Solo indirizzi web: un «javascript:» arrivato da un sito diventerebbe codice nella pagina (regola 10.2).
        if ($this->artist === '' || $this->title === '' || preg_match('#^https?://\S+$#iu', $url) !== 1) {
            throw new InvalidReview(__('inbox.incomplete_review', ['source' => $source]));
        }

        if ($this->score !== null && ($this->score < 0 || $this->score > self::MAX_SCORE)) {
            throw new InvalidReview(__('inbox.score_out_of_scale', ['source' => $source, 'max' => self::MAX_SCORE]));
        }
    }

    /** Un testo rovinato, che non è UTF-8, vale come se mancasse. */
    private static function readable(string $text): string
    {
        return mb_check_encoding($text, 'UTF-8') ? Str::squish($text) : '';
    }
}
