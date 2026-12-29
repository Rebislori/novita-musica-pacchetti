<?php

declare(strict_types=1);

return [
    'default' => 'sqlite',

    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            // I legami tra tabelle li difende il database (regola 7.1): SQLite di suo non lo fa.
            'foreign_key_constraints' => true,
            // La pagina si legge anche mentre il lavoro giornaliero scrive, e chi scrive aspetta il suo turno
            // fino a 5 secondi invece di fallire subito.
            'journal_mode' => 'WAL',
            'busy_timeout' => 5000,
            'synchronous' => 'NORMAL',
            // Una transazione prenota la scrittura all'inizio: due insieme si mettono in fila, non si scontrano a metà.
            'transaction_mode' => 'IMMEDIATE',
        ],
    ],
];
