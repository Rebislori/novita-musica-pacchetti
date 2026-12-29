<?php

declare(strict_types=1);

return [
    'driver' => env('SESSION_DRIVER', 'file'),
    // Minuti: 400 giorni, il massimo che un browser concede. Ripartono a ogni visita (D-0006).
    'lifetime' => 60 * 24 * 400,
    'cookie' => 'novita-musica-session',
    'encrypt' => true,
    // Il cookie non si legge dagli script della pagina e non parte dai collegamenti di altri siti.
    'http_only' => true,
    'same_site' => 'strict',
    // null: «solo HTTPS» quando la pagina è in HTTPS. In casa si apre in HTTP, come Lidarr, e con true
    // il browser non rimanderebbe il cookie.
    'secure' => null,
];
