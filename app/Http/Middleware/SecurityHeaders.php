<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le intestazioni di sicurezza di ogni risposta (regola 10.5). Niente HSTS:
 * la lista si apre in HTTP dalla rete di casa (D-0004).
 */
final class SecurityHeaders
{
    private const array HEADERS = [
        // Tutto vietato, poi solo file del programma. Niente script o stili scritti dentro la pagina: un testo
        // letto da un sito di recensioni non può diventare codice.
        'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; "
            ."font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        'X-Frame-Options' => 'DENY',
        // Il browser non indovina il tipo di un file.
        'X-Content-Type-Options' => 'nosniff',
        // Ai siti di recensioni non si dice da quale indirizzo di casa si arriva.
        'Referrer-Policy' => 'no-referrer',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), usb=(), payment=()',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->add(self::HEADERS);

        // La versione la aggiunge PHP per conto suo, fuori dalla risposta di Laravel: non si dice.
        header_remove('X-Powered-By');

        return $response;
    }
}
