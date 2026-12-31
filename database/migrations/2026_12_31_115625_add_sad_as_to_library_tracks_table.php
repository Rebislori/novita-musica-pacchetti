<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Il numero di Plex con cui si è vista la sua faccina triste: se il numero è cambiato, il file è un altro e non l'ha
        // tolta il proprietario (S-PLA-31).
        Schema::table('library_tracks', fn (Blueprint $table) => $table->integer('sad_as')->nullable());
    }

    public function down(): void
    {
        Schema::table('library_tracks', fn (Blueprint $table) => $table->dropColumn('sad_as'));
    }
};
