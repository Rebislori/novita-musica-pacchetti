<?php

declare(strict_types=1);

namespace App\Modules\Sources;

/** Ciò che si tiene di una recensione (S-SIT-11). */
final readonly class FoundReview
{
    /**
     * @param  bool  $isGenreGuessed  il genere viene dal testo e non da un'etichetta (S-SIT-08)
     * @param  bool  $shouldHaveScore  il sito di solito dà il voto a recensioni come questa (S-SIT-17)
     */
    public function __construct(
        public AlbumName $album,
        public ?float $score = null,
        public ?string $genre = null,
        public bool $isGenreGuessed = false,
        public bool $shouldHaveScore = false,
    ) {}
}
