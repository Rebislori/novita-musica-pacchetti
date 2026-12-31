<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playlists', function (Blueprint $table): void {
            $table->id();
            $table->rawColumn('kind', "varchar check (kind in ('samples', 'hearted_albums', 'artists_to_judge'))")->unique();
            // Il suo numero in Plex: vuoto finché non c'è niente da metterci, o se il proprietario l'ha cancellata (S-PLA-08).
            $table->integer('plex_id')->nullable();
            // Il Plex in cui sta: se il proprietario ne collega un altro, lì si rifà intera (S-PLA-16).
            $table->string('server')->default('');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('playlists');
    }
};
