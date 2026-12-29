<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Access\Owner;
use App\Support\Installation;
use Illuminate\Database\Seeder;
use LogicException;

/**
 * I dati finti, sempre gli stessi: con «make dati-finti» il database torna a
 * questo stato. Nella definitiva si rifiuta (regola 7.5). Ogni modulo
 * aggiunge qui i suoi; l'utente è uno solo e ha la password finta.
 */
final class DatabaseSeeder extends Seeder
{
    /** Si entra con questa in sviluppo e in prova. Non è un segreto: lì i dati sono finti. */
    private const string FAKE_PASSWORD = 'dati-finti';

    public function run(): void
    {
        if (! Installation::hasFakeData()) {
            throw new LogicException('I dati finti non entrano nella definitiva: usa la prova o lo sviluppo.');
        }

        Owner::setPassword(self::FAKE_PASSWORD);
    }
}
