<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('albums', function (Blueprint $table): void {
            $table->id();
            $table->string('artist');
            $table->string('title');
            $table->string('genre')->nullable();
            // Artista e titolo senza maiuscole, accenti e punteggiatura: due uguali sono lo stesso album (S-LIS-03).
            $table->string('artist_key');
            $table->string('title_key');
            // Giorni di calendario italiani: quando è entrato in «Da scegliere» e da quando non si vede più (S-LIS-07).
            $table->date('entered_on')->nullable();
            $table->date('leaves_on')->nullable()->index();
            // Vuoti insieme, finché l'album non è scelto (S-LIS-10). Gli stati sono quelli di «Scelti» (S-LIS-13).
            $table->dateTime('chosen_at')->nullable()->index();
            $table->rawColumn('status', "varchar check ((status is null) = (chosen_at is null) and status in ('searching', 'pending', 'downloading', 'downloaded', 'not_found'))")->nullable();
            // Solo per «In attesa»: quando si ricontrolla. Solo per «In download»: finito, ma fermo in Lidarr (S-LIS-13).
            $table->date('recheck_on')->nullable();
            $table->boolean('is_stalled')->default(false);
            // Tolto da «Scelti» con lo swipe (S-LIS-15).
            $table->boolean('is_removed')->default(false);
            $table->timestamps();

            $table->unique(['artist_key', 'title_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('albums');
    }
};
