<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_readings', function (Blueprint $table): void {
            // Una riga per sito: l'ultima lettura cominciata, e quando è riuscita l'ultima volta (S-SIT-01, S-SIT-02).
            $table->string('source')->primary();
            // Giorni di calendario italiani.
            $table->date('day')->nullable();
            $table->date('succeeded_on')->nullable();
            // Della lettura di quel giorno: i tentativi cominciati, e quando tocca al prossimo. Vuoto se è finita (S-SIT-13).
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_readings');
    }
};
