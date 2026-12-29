<?php

declare(strict_types=1);

return [
    'default' => 'local',

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Di suo Laravel apre un indirizzo per leggere e scrivere questi file: qui resta chiuso.
            'serve' => false,
            'throw' => true,
        ],
    ],
];
