<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Inbox\Album;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Le richieste a Plex, tutte da qui: legge la musica e i cuori, e scrive solo nella playlist che gli si dice (S-PLA-12).
 * Come risponde: docs/come-risponde-plex.md.
 *
 * @phpstan-import-type Item from PlexTrack
 *
 * @phpstan-type Container array{Metadata?: list<Item>, Directory?: list<array{key: string, type: string}>}
 */
final class Plex
{
    /** Come si presenta, qui e su plex.tv. */
    public const string PRODUCT = 'Novita musica';

    /** Oltre, non risponde (S-PLA-10). */
    private const int MAX_SECONDS = 30;

    /** Per collegarlo si provano più indirizzi: uno che non risponde subito non è quello. */
    private const int CHECK_SECONDS = 5;

    /** Le voci lette in una volta: di più non starebbero in memoria. */
    private const int PAGE = 500;

    /** Quanti brani nuovi si guardano al massimo in una libreria: se Plex la rifà da capo, sono tutti nuovi. */
    private const int MAX_RECENT = 5000;

    /** Quanti brani si aggiungono in una volta: stanno tutti nell'indirizzo della richiesta. */
    private const int MOST_ADDED = 100;

    private const int ARTISTS = 8;

    private const int ALBUMS = 9;

    private const int TRACKS = 10;

    /** Ha rifiutato almeno una scrittura, da quando si è cominciato a chiedergliene (S-PLA-10). */
    public private(set) bool $isRefusing = false;

    /** @var list<string>|null */
    private ?array $libraries = null;

    public function __construct(private readonly PlexConnection $connection) {}

    /** Risponde a questo indirizzo, accetta la chiave, e ha della musica? */
    public function hasMusic(): bool
    {
        return $this->libraries(self::CHECK_SECONDS) !== [];
    }

    /** @return Generator<PlexTrack> gli ultimi visti da Plex, dal più nuovo, una libreria dopo l'altra */
    public function recentTracks(CarbonImmutable $since): Generator
    {
        foreach ($this->musicLibraries() as $library) {
            $seen = 0;

            foreach ($this->items("library/sections/{$library}/all", ['type' => self::TRACKS, 'sort' => 'addedAt:desc']) as $item) {
                $track = PlexTrack::from($item);

                if ($track->addedAt < $since->getTimestamp() || ++$seen > self::MAX_RECENT) {
                    break;
                }

                yield $track;
            }
        }
    }

    /** @return Generator<PlexTrack> tutti i brani di un artista; nessuno se non c'è più */
    public function tracksOf(int $artistId): Generator
    {
        foreach ($this->items("library/metadata/{$artistId}/allLeaves") as $item) {
            yield PlexTrack::from($item);
        }
    }

    /** @return list<int> gli artisti con quel nome, scritto così o in un altro modo: chi sono lo dicono poi i file */
    public function artistsNamed(string $name): array
    {
        // Plex dà anche i nomi che lo contengono.
        return array_keys($this->search(self::ARTISTS, ['title' => $name], fn (array $item): bool => Album::key($item['title'] ?? '') === Album::key($name)));
    }

    /** @return array<int, PlexTrack> i brani di un album, per numero; nessuno se l'album non c'è più */
    public function tracksOfAlbum(int $albumId): array
    {
        $tracks = [];

        foreach ($this->items("library/metadata/{$albumId}/children") as $item) {
            $track = PlexTrack::from($item);
            $tracks[$track->id] = $track;
        }

        return $tracks;
    }

    /** @return array<int, PlexTrack> i brani degli album di Plex in cui sta questo disco: di solito uno, ma può averlo diviso */
    public function tracksAround(LibraryAlbum $album): array
    {
        $tracks = [];

        foreach ($album->tracksInPlex()->unique('plex_album_id') as $track) {
            $tracks += $this->tracksOfAlbum($track->plex_album_id);
        }

        return $tracks;
    }

    /** @return array<int, int> i brani col cuore, e quando lo hanno avuto */
    public function heartedTracks(): array
    {
        return $this->search(self::TRACKS, ['track.userRating' => PlexTrack::HEART], PlexTrack::hasHeart(...));
    }

    /** @return array<int, int> i brani con la faccina triste, e quando l'hanno avuta */
    public function sadTracks(): array
    {
        return $this->search(self::TRACKS, ['track.userRating' => PlexTrack::SAD_FACE], PlexTrack::hasSadFace(...));
    }

    /** @return array<int, int> */
    public function heartedAlbums(): array
    {
        return $this->search(self::ALBUMS, ['album.userRating' => PlexTrack::HEART], PlexTrack::hasHeart(...));
    }

    /** @return array<int, int> */
    public function heartedArtists(): array
    {
        return $this->search(self::ARTISTS, ['artist.userRating' => PlexTrack::HEART], PlexTrack::hasHeart(...));
    }

    /** @return array<int, int>|null ogni brano della playlist con il suo posto, nell'ordine; niente se la playlist non c'è più */
    public function playlist(int $id): ?array
    {
        if (($this->read("playlists/{$id}")['Metadata'] ?? []) === []) {
            return null;
        }

        $places = [];

        foreach ($this->items("playlists/{$id}/items") as $item) {
            // Lo stesso brano può esserci due volte, se ce lo ha messo il proprietario: conta il primo.
            $places[(int) $item['ratingKey']] ??= $item['playlistItemID'] ?? 0;
        }

        return $places;
    }

    /** Una playlist nuova, anche se ce n'è già una con lo stesso nome: quella non è del programma (S-PLA-15). Niente se Plex rifiuta quel brano. */
    public function createPlaylist(string $title, int $track): ?int
    {
        $answer = $this->write('POST', 'playlists', ['type' => 'audio', 'smart' => 0, 'title' => $title, 'uri' => $this->address($track)]);

        if ($answer === null) {
            return null;
        }

        /** @var array{MediaContainer?: Container} $created */
        $created = $answer->json();

        return (int) ($created['MediaContainer']['Metadata'][0]['ratingKey'] ?? throw $this->unavailable($answer));
    }

    /** @param list<int> $tracks in fondo, nell'ordine. Quali sono entrati lo dice la playlist: Plex può rifiutarne qualcuno */
    public function add(int $playlist, array $tracks): void
    {
        foreach (array_chunk($tracks, self::MOST_ADDED) as $some) {
            $answer = $this->write('PUT', "playlists/{$playlist}/items", ['uri' => $this->address(...$some)]);

            // Per un brano solo Plex può rifiutarli tutti: metà per volta, entrano gli altri.
            if ($answer === null && count($some) > 1) {
                array_map(fn (array $half) => $this->add($playlist, $half), array_chunk($some, intdiv(count($some) + 1, 2)));
            }
        }
    }

    /** @param int|null $after il posto dopo il quale metterlo, o niente per metterlo in cima */
    public function move(int $playlist, int $place, ?int $after): void
    {
        $this->write('PUT', "playlists/{$playlist}/items/{$place}/move", $after === null ? [] : ['after' => $after]);
    }

    /** Toglie il brano dalla playlist: la musica resta dov'è. */
    public function remove(int $playlist, int $place): void
    {
        $this->write('DELETE', "playlists/{$playlist}/items/{$place}");
    }

    private function address(int ...$tracks): string
    {
        return "server://{$this->connection->server}/com.plexapp.plugins.library/library/metadata/".implode(',', $tracks);
    }

    /** @return list<string> le librerie di musica: possono essere più di una (S-PLA-02) */
    private function libraries(int $maxSeconds = self::MAX_SECONDS): array
    {
        return $this->libraries ??= array_column(
            array_filter($this->read('library/sections', [], $maxSeconds)['Directory'] ?? [], fn (array $library): bool => $library['type'] === 'artist'),
            'key',
        );
    }

    /** @return list<string> le stesse. Se non ne vede nessuna è come se non rispondesse: senza, sembra che il proprietario abbia tolto cuori e faccine */
    private function musicLibraries(): array
    {
        return $this->libraries() ?: throw new PlexUnavailable(PlexProblem::NoAnswer, __('playlists.log_no_libraries'));
    }

    /**
     * @param  array<string, string|int>  $query
     * @param  callable(Item): bool  $isWanted
     * @return array<int, int> i numeri trovati, e quando il proprietario ha messo le stelle, in secondi dal 1970: 0 se non si sa
     */
    private function search(int $type, array $query, callable $isWanted): array
    {
        $found = [];

        foreach ($this->musicLibraries() as $library) {
            foreach ($this->items("library/sections/{$library}/all", ['type' => $type] + $query) as $item) {
                if ($isWanted($item)) {
                    $found[(int) $item['ratingKey']] = $item['lastRatedAt'] ?? 0;
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<string, string|int>  $query
     * @return Generator<Item> una pagina alla volta
     */
    private function items(string $path, array $query = []): Generator
    {
        $before = [];

        for ($start = 0; ; $start += self::PAGE) {
            $page = $this->read($path, $query + ['X-Plex-Container-Start' => $start, 'X-Plex-Container-Size' => self::PAGE])['Metadata'] ?? [];

            // Un elenco che non va a pagine ridarebbe sempre la stessa: senza questo il giro non finirebbe mai.
            if ($page === $before) {
                return;
            }

            foreach ($page as $item) {
                yield $item;
            }

            if (count($page) < self::PAGE) {
                return;
            }

            $before = $page;
        }
    }

    /**
     * @param  array<string, string|int>  $query
     * @return Container|null niente se non c'è
     */
    private function read(string $path, array $query = [], int $maxSeconds = self::MAX_SECONDS): ?array
    {
        $response = $this->send('GET', $path, $query, $maxSeconds);

        if ($response->notFound()) {
            return null;
        }

        /** @var array{MediaContainer?: Container}|null $answer */
        $answer = $response->successful() ? $response->json() : null;

        // Una lettura che non riesce non è una risposta vuota: una playlist «vuota» direbbe che i brani li ha tolti il proprietario.
        return $answer['MediaContainer'] ?? throw $this->unavailable($response);
    }

    /**
     * @param  array<string, string|int>  $query
     * @return Response|null niente se Plex rifiuta proprio questa scrittura, per esempio di un brano che non ha più: le altre vanno avanti
     */
    private function write(string $method, string $path, array $query = []): ?Response
    {
        $response = $this->send($method, $path, $query, self::MAX_SECONDS);

        if ($response->clientError()) {
            // Se le rifiuta tutte possono essere centinaia: nel log basta la prima.
            if (! $this->isRefusing) {
                Log::warning(__('playlists.log_refused', ['request' => "{$method} {$path}", 'status' => $response->status()]));
            }

            $this->isRefusing = true;

            return null;
        }

        return $response->successful() ? $response : throw $this->unavailable($response);
    }

    private function unavailable(Response $response): PlexUnavailable
    {
        return new PlexUnavailable(PlexProblem::NoAnswer, __('playlists.log_error_answer', ['status' => $response->status()]));
    }

    /** @param array<string, string|int> $query */
    private function send(string $method, string $path, array $query, int $maxSeconds): Response
    {
        $headers = ['X-Plex-Token' => $this->connection->key, 'X-Plex-Client-Identifier' => $this->connection->client, 'X-Plex-Product' => self::PRODUCT];

        try {
            // Un rinvio non si segue: la chiave finirebbe a un altro indirizzo.
            $response = Http::withHeaders($headers)->acceptJson()->withoutRedirecting()
                ->connectTimeout($maxSeconds)->timeout($maxSeconds)->send($method, "{$this->connection->address}/{$path}", ['query' => $query]);
        } catch (HttpClientException) {
            // Senza l'errore originale: porta con sé indirizzo e risposta.
            throw new PlexUnavailable(PlexProblem::NoAnswer, __('playlists.log_no_answer'));
        }

        return $response->unauthorized() ? throw new PlexUnavailable(PlexProblem::KeyRefused, __('playlists.log_key_refused')) : $response;
    }
}
