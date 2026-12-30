<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\Album;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Il catalogo che dice quale album è quello della lista: gli si chiede solo il codice (D-0013).
 *
 * @phpstan-import-type Entry from CatalogEntry
 */
final readonly class MusicBrainz
{
    private const string SEARCH = 'https://musicbrainz.org/ws/2/release-group';

    /** Oltre, non risponde (S-DOW-24). */
    private const int MAX_SECONDS = 30;

    /** Il massimo che dà in una volta: in cima ci sono le voci con quel titolo, poi il resto dell'artista. */
    private const int MAX_ENTRIES = 100;

    /** @param string $contact lo chiede a ogni programma: non va nel log (S-DOW-15) */
    public function __construct(private string $contact) {}

    /** Il codice dell'album, o niente se non c'è o non si riconosce. */
    public function find(Album $album, CarbonImmutable $now): ?string
    {
        // Sempre, anche prima della prima: il giro di prima può essere appena finito (S-DOW-15).
        Sleep::for(1)->second();

        try {
            // Un rinvio non si segue: il contatto finirebbe a un altro indirizzo.
            $response = Http::withUserAgent("NovitaMusica/1.0 ( {$this->contact} )")->withoutRedirecting()->connectTimeout(self::MAX_SECONDS)->timeout(self::MAX_SECONDS)
                ->get(self::SEARCH, ['query' => $this->query($album), 'fmt' => 'json', 'limit' => self::MAX_ENTRIES]);
        } catch (HttpClientException) {
            throw new CatalogUnavailable;
        }

        // Un nome che non sa leggere è come uno che non ha: riprovare fermerebbe tutti gli altri.
        if ($response->badRequest()) {
            return null;
        }

        /** @var list<Entry>|null $entries */
        $entries = $response->ok() ? $response->json('release-groups') : null;

        if ($entries === null) {
            throw new CatalogUnavailable;
        }

        return CatalogEntry::pick(collect($entries)->map(CatalogEntry::from(...)), $album, $now)?->code;
    }

    /** L'artista deve esserci; il titolo mette solo in ordine: «A//B» non trova «A // B», ma tra i dischi dell'artista c'è. */
    private function query(Album $album): string
    {
        return '+artist:"'.addcslashes($album->artist, '"\\').'" releasegroup:"'.addcslashes($album->title, '"\\').'"';
    }
}
