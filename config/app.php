<?php

declare(strict_types=1);

// Solo ciò che il programma cambia o che dipende dall'installazione: il resto lo mette Laravel
// (vendor/laravel/framework/config/app.php). Vale per ogni file di questa cartella.
return [
    'name' => 'Novità musica',
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),
    'key' => env('APP_KEY'),
    // Il file c'è solo in una versione installata (App\Support\Version).
    'version' => is_file(base_path('VERSIONE')) ? trim((string) file_get_contents(base_path('VERSIONE'))) : 'sviluppo',

    // Nel database le ore sono in UTC; a schermo l'ora italiana, da App\Support\LocalClock e Display.
    'timezone' => 'UTC',
    'display_timezone' => 'Europe/Rome',

    'locale' => 'it',
    'fallback_locale' => 'it',
];
