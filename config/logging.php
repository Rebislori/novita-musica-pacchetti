<?php

declare(strict_types=1);

use App\Support\MaskedLogFormatter;

// Un canale solo. Chiavi e indirizzi li copre App\Support\MaskedLogManager, su ogni canale (regola 9.1).
return [
    'default' => 'daily',

    'deprecations' => [
        'channel' => 'daily',
        'trace' => false,
    ],

    'channels' => [
        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/novita-musica.log'),
            'level' => env('LOG_LEVEL', 'warning'),
            'max_files' => 14,
            'replace_placeholders' => true,
            // Per gli errori durante l'accensione, quando MaskedLogManager non c'è ancora.
            'formatter' => MaskedLogFormatter::class,
        ],
    ],
];
