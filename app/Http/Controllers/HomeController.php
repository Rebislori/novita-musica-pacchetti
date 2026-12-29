<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Display;
use App\Support\Installation;
use App\Support\LocalClock;
use App\Support\Notices;
use App\Support\Version;
use Illuminate\Contracts\View\View;

/**
 * La pagina del programma vuoto: dice che è acceso, che ore sono in Italia
 * (così si vede subito se il fuso del container è giusto), quale versione è
 * installata e cosa non va. La lista la sostituisce con il primo modulo.
 */
final class HomeController
{
    public function __invoke(): View
    {
        $now = LocalClock::now();

        return view('home', [
            'notices' => Notices::current($now, (float) disk_free_space(storage_path())),
            'hasFakeData' => Installation::hasFakeData(),
            'now' => Display::dateTime($now),
            'version' => Version::label(),
        ]);
    }
}
