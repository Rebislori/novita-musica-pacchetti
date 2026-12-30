<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('followed_albums', function (Blueprint $table): void {
            $table->id();
            // Il codice di MusicBrainz: due album della lista con lo stesso codice sono uno solo (S-DOW-02).
            $table->string('catalog_code')->unique();
            // Il suo numero in Lidarr: può cambiare, se Lidarr torna a una copia vecchia (S-DOW-13).
            $table->integer('lidarr_id');
            // Le ricerche finite, e quando è finita l'ultima contata (S-DOW-10).
            $table->unsignedInteger('searches')->default(0);
            $table->dateTime('counted_at');
            // Giorni di calendario italiani: da quando si contano le ricerche, e quando tocca alla prossima.
            $table->date('searches_from');
            $table->date('next_search_on');
            // La ricerca chiesta e non ancora finita (S-DOW-12).
            $table->dateTime('asked_at')->nullable();
            // All'ultima lettura era nella coda di Lidarr; e com'è finito l'ultimo download, se non è arrivato (S-DOW-27).
            $table->boolean('is_queued')->default(false);
            $table->rawColumn('ending', "varchar check (ending in ('failed', 'stopped', 'vanished'))")->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('followed_albums');
    }
};
