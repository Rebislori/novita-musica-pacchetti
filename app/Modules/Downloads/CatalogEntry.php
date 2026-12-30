<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\Album;
use App\Support\LocalClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Una voce di MusicBrainz, e quale prendere per un album della lista (S-DOW-03, S-DOW-04).
 *
 * @phpstan-type Credit array{name: string, joinphrase?: string, artist: array{id: string}}
 * @phpstan-type Entry array{id: string, title: string, artist-credit: list<Credit>, primary-type?: string|null, secondary-types?: list<string>, first-release-date?: string}
 */
final readonly class CatalogEntry
{
    private const string ALBUM = 'Album';

    private const string EP = 'EP';

    private function __construct(
        public string $code,
        private string $artist,
        private string $artistCodes,
        private string $title,
        private ?string $type,
        private bool $isStudio,
        /** «2027-01-15», oppure solo «2027-01» o «2027», oppure niente. */
        private string $releasedOn,
    ) {}

    /** @param Entry $entry com'è nella risposta di MusicBrainz */
    public static function from(array $entry): self
    {
        $credits = $entry['artist-credit'];

        return new self(
            $entry['id'],
            implode('', array_map(fn (array $credit): string => $credit['name'].($credit['joinphrase'] ?? ''), $credits)),
            implode(' ', array_map(fn (array $credit): string => $credit['artist']['id'], $credits)),
            $entry['title'],
            $entry['primary-type'] ?? null,
            ($entry['secondary-types'] ?? []) === [],
            // Fin dove è scritta: «2027-??-12» dice solo l'anno.
            preg_match('/^\d{4}(-\d{2}){0,2}/', $entry['first-release-date'] ?? '', $date) === 1 ? $date[0] : '',
        );
    }

    /**
     * Quella giusta, o niente: nel dubbio non si scarica.
     *
     * @param  Collection<int, self>  $entries
     */
    public static function pick(Collection $entries, Album $album, CarbonImmutable $now): ?self
    {
        // Un singolo non basta mai: spesso esce prima dell'album, con lo stesso nome.
        $same = $entries->filter(fn (self $entry): bool => $album->isNamed($entry->artist, $entry->title) && in_array($entry->type, [self::ALBUM, self::EP], true));

        if (self::areOfManyArtists($same)) {
            $same = $same->filter(fn (self $entry): bool => $entry->isRecent($now));

            if (self::areOfManyArtists($same)) {
                return null;
            }
        }

        return $same->sortBy([
            fn (self $one, self $other): int => ($other->type === self::ALBUM) <=> ($one->type === self::ALBUM),
            fn (self $one, self $other): int => $other->isStudio <=> $one->isStudio,
            fn (self $one, self $other): int => $other->releasedOn <=> $one->releasedOn,
        ])->first();
    }

    /** @param Collection<int, self> $entries */
    private static function areOfManyArtists(Collection $entries): bool
    {
        return $entries->unique(fn (self $entry): string => $entry->artistCodes)->count() > 1;
    }

    /** Uscita da meno di un anno, o deve uscire. Una data incompleta vale dal suo primo giorno, come in S-DOW-10: «2027» diventa «2027-01-01». */
    private function isRecent(CarbonImmutable $now): bool
    {
        return $this->releasedOn !== '' && LocalClock::day(str_pad($this->releasedOn, 10, '-01'))->gt($now->subYear());
    }
}
