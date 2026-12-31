<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_albums', function (Blueprint $table): void {
            $table->id();
            // Il codice di MusicBrainz, che non cambia; il numero in Lidarr sì, se Lidarr torna a una copia vecchia.
            $table->string('catalog_code')->unique();
            $table->integer('lidarr_id');
            $table->string('artist_code')->index();
            $table->string('artist');
            $table->string('title');
            $table->date('released_on')->nullable();
            // Quando è arrivato (S-PLA-01); vuoto se in libreria c'era già. Nel database l'ora è UTC.
            $table->dateTime('arrived_at')->nullable();
            // Giorno di calendario italiano in cui i suoi brani escono da «Novità» (S-PLA-04).
            $table->date('leaves_on')->nullable()->index();
            // La fine dell'ultimo download letto in Lidarr: se ce n'è uno dopo, i file sono cambiati (S-PLA-09).
            $table->dateTime('downloaded_at')->nullable();
            // Da quando si aspetta che Plex ne veda i file; vuoto se li ha visti, o se non serve (S-PLA-02).
            $table->dateTime('waiting_since')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_albums');
    }
};
