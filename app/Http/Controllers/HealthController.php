<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Version;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Dice che il programma risponde, che il database si legge e quale versione è
 * installata. La chiede l'installazione prima di togliere la manutenzione
 * (server/novita-musica.sh), quindi non vuole la password (R-ACC-03).
 */
final class HealthController
{
    public function __invoke(): JsonResponse
    {
        // Se il database non si apre, l'errore va nel log e la risposta è 500.
        DB::table('owners')->count();

        return response()->json(['status' => 'ok', 'version' => Version::id()]);
    }
}
