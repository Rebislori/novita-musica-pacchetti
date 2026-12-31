<?php

declare(strict_types=1);

use App\Http\ErrorPage;
use App\Http\Middleware\SecurityHeaders;
use App\Modules\Access\SetPasswordCommand;
use App\Modules\Downloads\ConnectCommand as ConnectLidarrCommand;
use App\Modules\Playlists\ConnectCommand as ConnectPlexCommand;
use App\Modules\Playlists\UpdatePlaylistsCommand;
use App\Modules\Sources\ReadSourcesCommand;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Un errore non porta con sé i valori passati alle funzioni: tra loro può esserci la chiave di Lidarr o di Plex (regola 9.1).
ini_set('zend.exception_ignore_args', '1');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php')
    ->withCommands([SetPasswordCommand::class, ReadSourcesCommand::class, ConnectLidarrCommand::class, ConnectPlexCommand::class, UpdatePlaylistsCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        // Il primo di tutti: le intestazioni ci sono anche sulle risposte di errore.
        $middleware->prepend(SecurityHeaders::class);

        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->redirectUsersTo(fn (): string => route('home'));
        // Cambiata la password, le pagine già aperte altrove non valgono più (R-ACC-04).
        $middleware->authenticateSessions();
        // L'installazione prova la versione nuova prima di togliere la manutenzione.
        $middleware->preventRequestsDuringMaintenance(except: ['salute']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(fn (Response $response, Throwable $e, Request $request): Response => ErrorPage::replace($request, $response));
    })
    ->create();
