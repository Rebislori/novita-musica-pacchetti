<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_tracks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('library_album_id')->constrained()->cascadeOnDelete();
            // Dove sta il file, dalla cartella dell'artista in poi (S-PLA-02).
            $table->string('path');
            $table->string('title');
            $table->integer('disc');
            $table->integer('number');
            $table->integer('milliseconds');
            // I numeri di Plex per il brano, il suo album e il suo artista; il primo è vuoto se il file non c'è più.
            $table->integer('plex_id')->nullable()->index();
            $table->integer('plex_album_id')->index();
            $table->integer('plex_artist_id')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_tracks');
    }
};
