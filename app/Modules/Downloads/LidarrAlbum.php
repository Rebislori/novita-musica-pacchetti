<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use Carbon\CarbonImmutable;

/**
 * Un album com'è adesso in Lidarr, o nel suo catalogo se non è ancora in libreria.
 *
 * @phpstan-type Artist array{id?: int, foreignArtistId?: string, artistName?: string, path?: string}
 * @phpstan-type Answer array{id?: int, foreignAlbumId: string, title: string, monitored?: bool, releaseDate?: string, lastSearchTime?: string, releases?: list<mixed>, statistics?: array{trackFileCount?: int, totalTrackCount?: int}|null, artist?: Artist}
 */
final readonly class LidarrAlbum
{
    private function __construct(
        /** Zero se non è in libreria. */
        public int $id,
        public string $code,
        public string $title,
        public string $artist,
        public string $artistCode,
        /** Il numero dell'artista in Lidarr, e la sua cartella: ci stanno dentro tutti i suoi file. */
        public int $artistId,
        public string $artistFolder,
        public bool $isMonitored,
        /** Quanti brani ha. */
        public int $tracks,
        /** In libreria ce n'è almeno uno. */
        public bool $hasFiles,
        /** In libreria c'è tutto. */
        public bool $isWhole,
        /** «2027-01-15»: una data incompleta arriva già con il suo primo giorno (S-DOW-10). */
        public ?string $releasedOn,
        public ?CarbonImmutable $lastSearchAt,
        /** Ha già letto le sue edizioni: prima non sa quanto dura, e scarta tutto ciò che trova. */
        public bool $isReady,
    ) {}

    /**
     * @param  Answer  $answer
     * @param  Artist|null  $artist  se la risposta lo tiene fuori dall'album
     */
    public static function from(array $answer, ?array $artist = null): self
    {
        $artist ??= $answer['artist'] ?? [];
        $tracks = $answer['statistics']['totalTrackCount'] ?? 0;
        $files = $answer['statistics']['trackFileCount'] ?? 0;

        return new self(
            $answer['id'] ?? 0,
            $answer['foreignAlbumId'],
            $answer['title'],
            $artist['artistName'] ?? '',
            $artist['foreignArtistId'] ?? '',
            $artist['id'] ?? 0,
            $artist['path'] ?? '',
            $answer['monitored'] ?? false,
            $tracks,
            $files > 0,
            $tracks > 0 && $files >= $tracks,
            isset($answer['releaseDate']) ? CarbonImmutable::parse($answer['releaseDate'])->toDateString() : null,
            // Nel database l'ora si salva senza frazioni: con quelle, la stessa ricerca sembrerebbe nuova.
            isset($answer['lastSearchTime']) ? CarbonImmutable::parse($answer['lastSearchTime'])->startOfSecond() : null,
            ($answer['releases'] ?? []) !== [],
        );
    }

    /** È già uscito, e in libreria non ce n'è niente (S-PLA-19). Senza una data non si sa se è uscito. */
    public function isMissing(CarbonImmutable $now): bool
    {
        return ! $this->hasFiles && $this->releasedOn !== null && $this->releasedOn <= $now->toDateString();
    }
}
