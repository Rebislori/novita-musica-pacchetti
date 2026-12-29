<?php

declare(strict_types=1);

use App\Modules\Access\Owner;

// Un utente solo, ricordato dal telefono (D-0006). Niente recupero della password: si rifà dalla console.
return [
    'defaults' => ['guard' => 'web'],
    'guards' => ['web' => ['driver' => 'session', 'provider' => 'owner']],
    'providers' => ['owner' => ['driver' => 'eloquent', 'model' => Owner::class]],
];
