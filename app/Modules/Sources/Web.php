<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Dom\HTMLDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Le richieste a un sito, una alla volta e con le sue regole (S-SIT-10): aspetta
 * quanto chiede e si presenta come programma.
 */
final class Web
{
    private const string USER_AGENT = 'NovitaMusica/1.0';

    /** Oltre, il sito non risponde (S-SIT-12). */
    private const int MAX_SECONDS = 30;

    /** Un rinvio si segue solo in HTTPS: gli apparecchi di casa, a cui non deve portare, di solito rispondono solo in HTTP. */
    private const array REDIRECTS = ['protocols' => ['https']];

    /** «Non c'è» e «non c'è più». */
    private const array MISSING = [404, 410];

    private bool $hasAsked = false;

    /**
     * @param  int  $pauseSeconds  l'attesa che il sito chiede tra due richieste (docs/terzi.md)
     * @param  string|null  $certificates  un file di certificati in più, oltre a quelli del sistema
     */
    public function __construct(private readonly int $pauseSeconds, private readonly ?string $certificates = null) {}

    public function page(string $url): HTMLDocument
    {
        return HTMLDocument::createFromString($this->get($url), LIBXML_NOERROR);
    }

    public function get(string $url): string
    {
        if ($this->hasAsked) {
            Sleep::for($this->pauseSeconds)->seconds();
        }

        $this->hasAsked = true;

        try {
            return Http::withUserAgent(self::USER_AGENT)->connectTimeout(self::MAX_SECONDS)->timeout(self::MAX_SECONDS)
                ->withOptions(['verify' => $this->certificates ?? true, 'allow_redirects' => self::REDIRECTS])->get($url)->throw()->body();
        } catch (ConnectionException $error) {
            throw new SourceUnreadable(__('sources.no_answer'), previous: $error);
        } catch (RequestException $error) {
            // Senza l'errore originale: porta con sé un pezzo della pagina (S-SIT-11).
            $status = $error->response->status();

            throw new SourceUnreadable(__('sources.error_answer', ['status' => $status]), in_array($status, self::MISSING, true));
        }
    }
}
