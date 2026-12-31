<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placements', function (Blueprint $table): void {
            $table->id();
            // Un album entra in una playlist una volta sola: la riga resta anche quando ne è uscito (S-PLA-06).
            $table->foreignId('playlist_id')->constrained();
            $table->foreignId('library_album_id')->constrained()->cascadeOnDelete();
            $table->unique(['playlist_id', 'library_album_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('placements');
    }
};
