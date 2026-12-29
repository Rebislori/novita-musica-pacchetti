<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le pagine di errore, in italiano e con la nostra intelaiatura. Quelle di
 * Laravel sono in inglese e hanno stili scritti dentro, che la politica dei
 * contenuti blocca. In sviluppo resta la sua, con i dettagli dell'errore.
 */
final class ErrorPage
{
    public static function replace(Request $request, Response $response): Response
    {
        $isError = $response->isClientError() || $response->isServerError();

        // Chi chiede JSON è uno script: una pagina non saprebbe leggerla.
        if (! $isError || Config::boolean('app.debug') || $request->expectsJson()) {
            return $response;
        }

        $texts = match (true) {
            $response->getStatusCode() === Response::HTTP_SERVICE_UNAVAILABLE => ['title' => __('errors.update_title'), 'help' => __('errors.update_help')],
            $response->getStatusCode() === Response::HTTP_TOO_MANY_REQUESTS => ['title' => __('errors.attempts_title'), 'help' => __('errors.attempts_help')],
            $response->isServerError() => ['title' => __('errors.server_title'), 'help' => __('errors.server_help')],
            $response->isNotFound() => ['title' => __('errors.missing_title'), 'help' => __('errors.missing_help')],
            default => ['title' => __('errors.request_title'), 'help' => __('errors.request_help')],
        };

        return response(view('error', $texts), $response->getStatusCode(), Arr::except($response->headers->all(), 'content-type'));
    }
}
