<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Config;

/**
 * Quale installazione è questa. Chi non è nell'elenco vale come la
 * definitiva: un nome dimenticato o sbagliato chiude, non apre (regola 7.5).
 */
final class Installation
{
    private const array WITH_FAKE_DATA = ['local', 'testing', 'staging'];

    public static function hasFakeData(): bool
    {
        // Non App::environment(): con «--env=testing» direbbe testing anche nella definitiva, con il database vero.
        return in_array(Config::string('app.env'), self::WITH_FAKE_DATA, true);
    }
}
