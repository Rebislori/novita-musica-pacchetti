<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Le richieste a Lidarr, tutte da qui: cosa si può chiedergli lo dice S-DOW-19, come risponde
 * docs/come-risponde-lidarr.md.
 *
 * @phpstan-import-type Answer from LidarrAlbum
 * @phpstan-import-type Artist from LidarrAlbum
 * @phpstan-import-type Event from History
 */
final readonly class Lidarr
{
    /** Oltre, non risponde (S-DOW-14). */
    private const int MAX_SECONDS = 30;

    /** Per sapere solo se il catalogo va: si chiede dopo che ha già fatto aspettare, e un giro deve stare in un minuto. */
    private const int CATALOG_CHECK_SECONDS = 10;

    /** Come si presenta, qualunque nome gli sia stato dato: con la stessa API ci sono anche altri programmi. */
    private const string APP_NAME = 'Lidarr';

    public function __construct(private Connection $connection) {}

    /** Risponde, è proprio lui, e accetta la chiave? */
    public function check(): void
    {
        $response = $this->send('GET', 'system/status');

        if ($response->serverError()) {
            throw $this->unavailable($response);
        }

        if ($response->json('appName') !== self::APP_NAME) {
            throw new LidarrUnavailable(LidarrProblem::NotLidarr, __('downloads.log_not_lidarr'));
        }
    }

    /** L'album con questo codice, dalla libreria o dal suo catalogo; niente se non lo conosce. */
    public function lookUp(string $code): ?LidarrAlbum
    {
        /** @var list<Answer> $found */
        $found = $this->wanted($this->askCatalog('GET', 'album/lookup', ['query' => ['term' => "lidarr:{$code}"]]))->json();

        return $found === [] ? null : LidarrAlbum::from($found[0]);
    }

    /**
     * Il suo catalogo risponde, sugli album e sugli artisti? Si chiede di un codice che non esiste: se va dice che non
     * lo conosce. Ogni volta uno nuovo, perché una risposta tenuta da parte lungo la strada sembrerebbe buona.
     */
    public function isCatalogUp(): bool
    {
        try {
            foreach (['album/lookup', 'artist/lookup'] as $path) {
                $this->askCatalog('GET', $path, [
                    'query' => ['term' => 'lidarr:'.Str::uuid()],
                    'connect_timeout' => self::CATALOG_CHECK_SECONDS,
                    'timeout' => self::CATALOG_CHECK_SECONDS,
                ]);
            }
        } catch (EntryUnavailable) {
            return false;
        }

        return true;
    }

    /**
     * Aggiunge solo questo album (S-DOW-07). Se l'artista c'è già, Lidarr ne ignora le impostazioni scritte qui
     * (S-DOW-08). La ricerca si chiede dopo, quando ha letto le edizioni.
     */
    public function add(LidarrAlbum $album): LidarrAlbum
    {
        /** @var list<array{path: string, defaultQualityProfileId: int, defaultMetadataProfileId: int, defaultTags?: list<int>}> $folders */
        $folders = $this->data('rootfolder')->json();

        if ($folders === []) {
            throw new AlbumRefused(__('downloads.log_no_folder'));
        }

        $folder = $folders[0];
        /** @var Answer $added */
        $added = $this->wanted($this->askCatalog('POST', 'album', ['json' => [
            'foreignAlbumId' => $album->code,
            'title' => $album->title,
            'monitored' => true,
            'anyReleaseOk' => true,
            // Se il catalogo non ha la copertina Lidarr tiene queste, e senza l'elenco rifiuta l'album.
            'images' => [],
            'addOptions' => ['searchForNewAlbum' => false],
            // Niente «addOptions» dell'artista: con quelle Lidarr smette di seguire un secondo album scelto subito dopo.
            'artist' => [
                'foreignArtistId' => $album->artistCode,
                'artistName' => $album->artist,
                'qualityProfileId' => $folder['defaultQualityProfileId'],
                'metadataProfileId' => $folder['defaultMetadataProfileId'],
                'rootFolderPath' => $folder['path'],
                'tags' => $folder['defaultTags'] ?? [],
                'monitored' => true,
                'monitorNewItems' => 'none',
            ],
        ]]))->json();

        return LidarrAlbum::from($added);
    }

    /** Lo fa risultare da scaricare: solo lui, senza toccare l'artista (S-DOW-08). */
    public function monitor(int $id): void
    {
        $this->wanted($this->send('PUT', 'album/monitor', ['json' => ['albumIds' => [$id], 'monitored' => true]]));
    }

    public function search(int $id): void
    {
        $this->wanted($this->send('POST', 'command', ['json' => ['name' => 'AlbumSearch', 'albumIds' => [$id]]]));
    }

    /** Leggera: conta solo i brani di quell'artista. Niente se quel numero non c'è più. */
    public function album(int $id): ?LidarrAlbum
    {
        $response = $this->send('GET', "album/{$id}");

        if ($response->notFound()) {
            return null;
        }

        /** @var Answer $album */
        $album = $this->successful($response)->json();

        return LidarrAlbum::from($album);
    }

    /** Pesante: conta i brani di tutta la libreria. Solo per un album che non è più al suo numero. */
    public function albumByCode(string $code): ?LidarrAlbum
    {
        /** @var list<Answer> $found */
        $found = $this->data('album', ['foreignAlbumId' => $code])->json();

        return $found === [] ? null : LidarrAlbum::from($found[0]);
    }

    /** @return array<int, QueuedAlbum> gli album in coda, per numero */
    public function queue(): array
    {
        /** @var list<array{albumId?: int, album?: Answer, artist?: Artist, trackedDownloadState?: string, trackedDownloadStatus?: string}> $items */
        $items = $this->data('queue/details', ['includeArtist' => 'true', 'includeAlbum' => 'true'])->json();
        $queue = [];

        foreach ($items as $item) {
            // Senza album è un download che Lidarr non ha riconosciuto.
            if (isset($item['albumId'], $item['album'])) {
                $id = $item['albumId'];
                $isStuck = QueuedAlbum::isStuck($item['trackedDownloadState'] ?? '', $item['trackedDownloadStatus'] ?? '');
                // Lo stesso album può esserci due volte: è fermo se lo sono tutti e due.
                $isStalled = $isStuck && ($queue[$id]->isStalled ?? true);
                $queue[$id] = new QueuedAlbum(LidarrAlbum::from($item['album'], $item['artist'] ?? null), $isStalled);
            }
        }

        return $queue;
    }

    public function history(CarbonImmutable $since): History
    {
        /** @var list<Event> $events */
        $events = $this->data('history/since', ['date' => $since->toIso8601ZuluString()])->json();

        return History::from($events);
    }

    /** @param array<string, string> $query */
    private function data(string $path, array $query = []): Response
    {
        return $this->successful($this->send('GET', $path, ['query' => $query]));
    }

    /** Una lettura che non riesce non è una risposta vuota: una coda «vuota» direbbe che i download sono stati fermati. */
    private function successful(Response $response): Response
    {
        return $this->isReadable($response) ? $response : throw $this->unavailable($response);
    }

    /** La risposta su un album da consegnare o da cercare: un errore ferma solo lui (S-DOW-12, S-DOW-16). */
    private function wanted(Response $response): Response
    {
        if ($this->isReadable($response)) {
            return $response;
        }

        // Solo un «400» ha un motivo scritto per le persone; negli altri c'è il testo di un'eccezione, che può contenere di tutto (S-DOW-18).
        $reasons = $response->badRequest() ? array_filter($response->collect()->pluck('errorMessage')->all(), is_string(...)) : [];

        throw new AlbumRefused(trim(__('downloads.log_refusal', ['status' => $response->status()]).' '.implode(' ', $reasons)));
    }

    private function isReadable(Response $response): bool
    {
        return $response->successful() && is_array($response->json());
    }

    private function unavailable(Response $response): LidarrUnavailable
    {
        return new LidarrUnavailable(LidarrProblem::NoAnswer, __('downloads.log_error_answer', ['status' => $response->status()]));
    }

    /**
     * Per queste Lidarr interroga il suo catalogo: può dare errore, o metterci troppo. Se intanto lui risponde, non è spento.
     *
     * @param  array<string, mixed>  $options
     */
    private function askCatalog(string $method, string $path, array $options): Response
    {
        try {
            $response = $this->send($method, $path, $options);
        } catch (LidarrUnavailable) {
            $this->check();

            throw new EntryUnavailable(__('downloads.log_silent_catalog'));
        }

        // Cercando dà sempre 503, aggiungendo anche 500: il numero non dice di chi è la colpa.
        return $response->serverError() ? throw new EntryUnavailable(__('downloads.log_refusal', ['status' => $response->status()])) : $response;
    }

    /** @param array<string, mixed> $options */
    private function send(string $method, string $path, array $options = []): Response
    {
        try {
            // Un rinvio non si segue: la chiave finirebbe a un altro indirizzo.
            $response = Http::withHeader('X-Api-Key', $this->connection->key)->withoutRedirecting()
                ->connectTimeout(self::MAX_SECONDS)->timeout(self::MAX_SECONDS)->send($method, "{$this->connection->address}/api/v1/{$path}", $options);
        } catch (HttpClientException) {
            // Non risponde, o smette a metà di un errore. Senza l'errore originale: porta con sé indirizzo e risposta.
            throw new LidarrUnavailable(LidarrProblem::NoAnswer, __('downloads.log_no_answer'));
        }

        return $response->unauthorized() ? throw new LidarrUnavailable(LidarrProblem::KeyRefused, __('downloads.log_key_refused')) : $response;
    }
}
