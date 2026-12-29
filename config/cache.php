<?php

declare(strict_types=1);

// Su file: un utente solo, nessun servizio in più da tenere acceso (D-0005).
return [
    'default' => env('CACHE_STORE', 'file'),
    'prefix' => 'novita-musica-cache-',
];
