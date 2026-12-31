<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deleted_albums', function (Blueprint $table): void {
            $table->id();
            // Il codice di MusicBrainz: per completare un artista non si riscarica (S-PLA-29).
            $table->string('catalog_code')->unique();
            $table->string('artist');
            $table->string('title');
            // Quando il programma ne ha visto la prima faccina triste: senza, o prima di sette giorni, nessun disco si cancella (D-0016, punto 4).
            $table->timestamp('face_seen_at');
            $table->timestamp('deleted_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_albums');
    }
};
