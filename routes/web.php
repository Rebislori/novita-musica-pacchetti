<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Modules\Access\LoginController;
use App\Modules\Inbox\InboxController;
use Illuminate\Support\Facades\Route;

// Senza password solo queste due (docs/accessi.md): ogni altra pagina va nel gruppo qui sotto.
Route::get('salute', HealthController::class)->withoutMiddleware('web')->name('health');

Route::middleware('guest')->group(function (): void {
    Route::get('entra', [LoginController::class, 'show'])->name('login');
    // Cinque prove al minuto: chi prova password a caso si ferma, chi sbaglia a scrivere no.
    Route::post('entra', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', [InboxController::class, 'toChoose'])->name('home');
    Route::get('scelti', [InboxController::class, 'chosen'])->name('chosen');
    Route::post('album/{album}/scarica', [InboxController::class, 'choose'])->name('albums.choose');
    Route::post('album/{album}/annulla', [InboxController::class, 'undoChoice'])->name('albums.undo');
    Route::post('album/{album}/scarta', [InboxController::class, 'dismiss'])->name('albums.dismiss');
    Route::post('album/{album}/recupera', [InboxController::class, 'undoDismissal'])->name('albums.undo_dismissal');
    Route::post('album/{album}/togli', [InboxController::class, 'remove'])->name('albums.remove');
    Route::post('album/{album}/rimetti', [InboxController::class, 'restore'])->name('albums.restore');
});
