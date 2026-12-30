<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('albums', function (Blueprint $table): void {
            // Il genere viene dal testo di una recensione: si vede con «circa», e il primo sicuro prende il suo posto (S-SIT-08).
            $table->boolean('is_genre_guessed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table): void {
            $table->dropColumn('is_genre_guessed');
        });
    }
};
