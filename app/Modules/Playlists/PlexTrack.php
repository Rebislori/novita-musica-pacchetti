<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Illuminate\Support\Str;

/**
 * Un brano com'è adesso in Plex.
 *
 * @phpstan-type Item array{ratingKey: string, parentRatingKey?: string, grandparentRatingKey?: string, title?: string, index?: int, parentIndex?: int, duration?: int, userRating?: int|float, lastRatedAt?: int, addedAt?: int, playlistItemID?: int, Media?: list<array{Part?: list<array{file?: string}>}>}
 */
final readonly class PlexTrack
{
    /** Il cuore di Symfonium, sulla scala di Plex: cinque stelle. */
    public const int HEART = 10;

    /** La sua faccina triste: una stella (S-PLA-24). */
    public const int SAD_FACE = 2;

    /** @param list<string> $files più di uno se in Plex il brano ha due versioni */
    private function __construct(
        public int $id,
        public int $albumId,
        public int $artistId,
        public string $title,
        public int $disc,
        public int $number,
        /** Quanto dura, in millesimi di secondo. */
        public int $milliseconds,
        /** Quando Plex lo ha visto la prima volta, in secondi dal 1970. */
        public int $addedAt,
        public array $files,
    ) {}

    /** @param Item $item */
    public static function from(array $item): self
    {
        $parts = array_merge(...array_map(fn (array $media): array => $media['Part'] ?? [], $item['Media'] ?? []));

        return new self(
            (int) $item['ratingKey'],
            (int) ($item['parentRatingKey'] ?? 0),
            (int) ($item['grandparentRatingKey'] ?? 0),
            $item['title'] ?? '',
            $item['parentIndex'] ?? 1,
            $item['index'] ?? 0,
            $item['duration'] ?? 0,
            $item['addedAt'] ?? 0,
            array_values(array_filter(array_column($parts, 'file'))),
        );
    }

    /** @param Item $item un brano, un album o un artista */
    public static function hasHeart(array $item): bool
    {
        return self::isRated($item, self::HEART);
    }

    /** @param Item $item */
    public static function hasSadFace(array $item): bool
    {
        return self::isRated($item, self::SAD_FACE);
    }

    /** @param Item $item */
    private static function isRated(array $item, int $stars): bool
    {
        // Plex scrive «10» o «10.0», a seconda di chi ha messo le stelle.
        return (float) ($item['userRating'] ?? 0) === (float) $stars;
    }

    /** È nella stessa cartella di quel file di Lidarr: se il suo numero ora è di un'altra musica, no (S-PLA-16). */
    public function isBeside(string $path): bool
    {
        return array_any($this->files, fn (string $file): bool => Str::endsWith(dirname($file), '/'.dirname($path)));
    }

    /**
     * Quale dei file di Lidarr è: conta la fine del percorso, perché l'inizio cambia (S-PLA-02).
     *
     * @param  array<string, list<string>>  $wanted  raggruppati per nome del file
     */
    public function fileAmong(array $wanted): ?string
    {
        foreach ($this->files as $file) {
            foreach ($wanted[basename($file)] ?? [] as $path) {
                if (Str::endsWith($file, "/{$path}")) {
                    return $path;
                }
            }
        }

        return null;
    }
}
