<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placed_tracks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('placement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_track_id')->constrained()->cascadeOnDelete();
            // Deve stare nella playlist; falso se il suo tempo è finito, o se lo ha tolto il proprietario.
            $table->boolean('is_wanted')->default(true);
            // Il numero di Plex con cui adesso è nella playlist, visto lì; vuoto se non c'è (S-PLA-16).
            $table->integer('placed_as')->nullable();
            $table->unique(['placement_id', 'library_track_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('placed_tracks');
    }
};
