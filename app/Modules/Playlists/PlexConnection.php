<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Support\Installation;
use App\Support\MaskedLogFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

/**
 * Dove sta Plex e la sua chiave, che apre tutto Plex e non solo la musica. Stanno in un file del container che legge
 * solo il programma, fuori dal database, come quelli di Lidarr (docs/ambiente.md).
 */
final readonly class PlexConnection
{
    private const int ONLY_THE_PROGRAM = 0600;

    /**
     * Chi ne ha uno in mano può fare errori che lo contengono: da qui il log lo copre (S-PLA-13).
     *
     * @param  string  $client  il nome con cui il programma si presenta a Plex: la chiave vale solo con quello
     * @param  string  $server  il codice di quel Plex, che non cambia con l'indirizzo
     * @param  CarbonImmutable  $since  la prima volta che quel Plex è stato collegato: i cuori messi prima non contano (S-PLA-23)
     */
    public function __construct(public string $address, public string $key, public string $client, public string $server, public CarbonImmutable $since)
    {
        MaskedLogFormatter::hide((string) parse_url($address, PHP_URL_HOST), $key);
    }

    /** Niente se non è mai stato collegato. Dove ci sono dati finti non vale nemmeno uno copiato dalla definitiva (S-PLA-14). */
    public static function saved(): ?self
    {
        if (Installation::hasFakeData() || ! File::exists(self::path())) {
            return null;
        }

        /** @var array{address: string, key: string, client: string, server: string, since: string} $saved */
        $saved = File::json(self::path(), JSON_THROW_ON_ERROR);

        return new self($saved['address'], $saved['key'], $saved['client'], $saved['server'], CarbonImmutable::parse($saved['since']));
    }

    public function save(): void
    {
        $values = ['address' => $this->address, 'key' => $this->key, 'client' => $this->client, 'server' => $this->server, 'since' => $this->since->toIso8601String()];
        // In un colpo solo: se si spegne a metà resta il collegamento di prima.
        File::replace(self::path(), json_encode($values, JSON_THROW_ON_ERROR), self::ONLY_THE_PROGRAM);
    }

    private static function path(): string
    {
        return storage_path('app/plex.json');
    }
}
