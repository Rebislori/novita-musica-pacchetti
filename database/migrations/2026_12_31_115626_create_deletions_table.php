<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deletions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('library_album_id')->unique()->constrained()->cascadeOnDelete();
            // L'ultima faccina triste che si è vista: un cuore più nuovo salva il disco (S-PLA-25).
            $table->timestamp('face_at');
            // È comparso in «Da cancellare»: da qui sta nell'avviso (S-PLA-33).
            $table->boolean('has_appeared')->default(false);
            // Il primo giorno in cui si può cancellare; vuoto se i giorni non corrono (S-PLA-26, S-PLA-31).
            $table->date('due_on')->nullable();
            // Cosa impedisce di cancellarlo, e da quando (S-PLA-28).
            $table->rawColumn('stuck_on', "varchar check ((stuck_on is null) = (stuck_since is null) and stuck_on in ('incomplete', 'different_files', 'queued', 'lidarr_silent', 'gone', 'not_deleted'))")->nullable();
            $table->timestamp('stuck_since')->nullable();
            // Quando a Lidarr si è detto di non seguirlo più: da qui i suoi file spariscono perché lo vuole il programma (S-PLA-29).
            $table->timestamp('started_at')->nullable();
            // I numeri che i file avevano allora in Lidarr: se poi ne ha altri, il disco è stato riscaricato (S-PLA-29).
            $table->json('files')->nullable();
            // Lidarr ha già cominciato, almeno una volta: se poi il disco si salva, qualche brano può essere nel cestino (S-PLA-30).
            $table->boolean('has_begun')->default(false);
            // I file non ci sono più: resta da toglierlo dalla playlist.
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deletions');
    }
};
