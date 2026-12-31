<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Support\MaskedLogFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Il collegamento con plex.tv: un codice da scrivere sul telefono al posto della chiave, e l'elenco dei Plex di
 * quell'account (S-PLA-11). Serve solo al comando; poi si parla con il Plex di casa.
 *
 * @phpstan-type Server array{provides?: string, owned?: bool, accessToken?: string|null, clientIdentifier: string, connections?: list<array{address: string, port: int, uri: string, local?: bool}>}
 */
final class PlexAccount
{
    private const string ADDRESS = 'https://plex.tv/api/v2';

    private const int MAX_SECONDS = 20;

    private const int SECONDS_BETWEEN_CHECKS = 2;

    /** Cinque minuti in tutto (S-PLA-11). */
    private const int CHECKS = 150;

    private string $key = '';

    private function __construct(private readonly string $client, private readonly int $pin, public readonly string $code) {}

    /** Un nome nuovo ogni volta: rinunciare a un collegamento non deve togliere quello di prima. Niente se plex.tv non risponde. */
    public static function ask(): ?self
    {
        $client = (string) Str::uuid();
        /** @var array{id?: int, code?: string}|null $pin */
        $pin = self::send('POST', 'pins', $client)?->json();

        return isset($pin['id'], $pin['code']) ? new self($client, $pin['id'], $pin['code']) : null;
    }

    /** Aspetta che il codice sia usato. */
    public function waitForOwner(): bool
    {
        for ($check = 0; $check < self::CHECKS && $this->key === ''; $check++) {
            Sleep::for(self::SECONDS_BETWEEN_CHECKS)->seconds();
            /** @var array{authToken?: string|null}|null $pin */
            $pin = self::send('GET', "pins/{$this->pin}", $this->client)?->json();
            $this->key = $pin['authToken'] ?? '';
        }

        MaskedLogFormatter::hide($this->key);

        return $this->key !== '';
    }

    /**
     * Il primo Plex dell'account che risponde da qui e ha della musica, prima in HTTP: in casa basta.
     *
     * @param  PlexConnection|null  $saved  il collegamento di prima: se il Plex è quello, i cuori contano da allora (S-PLA-23)
     */
    public function findPlex(?PlexConnection $saved, CarbonImmutable $now): ?PlexConnection
    {
        /** @var list<Server> $servers */
        $servers = self::send('GET', 'resources?includeHttps=1', $this->client, $this->key)?->json() ?? [];

        foreach ($servers as $server) {
            $since = $saved?->server === $server['clientIdentifier'] ? $saved->since : $now;

            foreach ($this->addresses($server) as $address) {
                $connection = new PlexConnection($address, $server['accessToken'] ?? $this->key, $this->client, $server['clientIdentifier'], $since);

                if (rescue(fn (): bool => new Plex($connection)->hasMusic(), false, false)) {
                    return $connection;
                }
            }
        }

        return null;
    }

    /** Un collegamento che non serve non resta tra quelli dell'account. */
    public function leave(): void
    {
        self::send('DELETE', 'users/signout', $this->client, $this->key);
    }

    /**
     * @param  Server  $server
     * @return list<string> solo quelli di casa: un altro account, o un Plex di fuori, non è quello di Symfonium
     */
    private function addresses(array $server): array
    {
        if (! ($server['owned'] ?? false) || ! str_contains($server['provides'] ?? '', 'server')) {
            return [];
        }

        $local = array_values(array_filter($server['connections'] ?? [], fn (array $connection): bool => $connection['local'] ?? false));

        return [...array_map(fn (array $connection): string => "http://{$connection['address']}:{$connection['port']}", $local), ...array_column($local, 'uri')];
    }

    private static function send(string $method, string $path, string $client, string $key = ''): ?Response
    {
        $headers = array_filter(['X-Plex-Client-Identifier' => $client, 'X-Plex-Product' => Plex::PRODUCT, 'X-Plex-Token' => $key]);

        try {
            $response = Http::withHeaders($headers)->acceptJson()->withoutRedirecting()
                ->connectTimeout(self::MAX_SECONDS)->timeout(self::MAX_SECONDS)->send($method, self::ADDRESS."/{$path}");
        } catch (HttpClientException) {
            return null;
        }

        return $response->successful() ? $response : null;
    }
}
