<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discography_albums', function (Blueprint $table): void {
            $table->id();
            // Un disco si chiede una volta sola, chiunque sia l'album che ha preso il cuore (S-PLA-19).
            $table->string('catalog_code')->unique();
            $table->integer('lidarr_id');
            $table->string('title');
            // Vuoto finché non è il suo turno, e di nuovo vuoto se da Lidarr sparisce.
            $table->foreignId('followed_album_id')->nullable()->constrained()->nullOnDelete();
            // Lo stesso stato di un album scelto; vuoto finché non è il suo turno.
            $table->rawColumn('status', "varchar check (status in ('searching', 'pending', 'downloading', 'downloaded', 'not_found'))")->nullable();
            $table->boolean('is_stalled')->default(false);
            // Giorno di calendario italiano: quando si riprova, se Lidarr lo ha rifiutato.
            $table->date('due_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discography_albums');
    }
};
