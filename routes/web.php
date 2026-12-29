<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Modules\Access\LoginController;
use Illuminate\Support\Facades\Route;

// Senza password solo queste due (docs/accessi.md): ogni altra pagina va nel gruppo qui sotto.
Route::get('salute', HealthController::class)->withoutMiddleware('web')->name('health');

Route::middleware('guest')->group(function (): void {
    Route::get('entra', [LoginController::class, 'show'])->name('login');
    // Cinque prove al minuto: chi prova password a caso si ferma, chi sbaglia a scrivere no.
    Route::post('entra', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
});
