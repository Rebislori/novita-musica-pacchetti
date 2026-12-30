<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table): void {
            $table->id();
            // Un album della lista si consegna una volta sola (S-DOW-02).
            $table->foreignId('album_id')->unique()->constrained();
            // Vuoto finché Lidarr non lo ha, e di nuovo vuoto se da lì sparisce (S-DOW-13).
            $table->foreignId('followed_album_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('tried_at')->nullable();
            // Giorni di calendario italiani: quando si riprova, vuoto se non si riprova più; e da quando è «In attesa» (S-DOW-06).
            $table->date('due_on')->nullable();
            $table->date('pending_since')->nullable();
            // Quante volte Lidarr lo ha rifiutato (S-DOW-16).
            $table->unsignedInteger('refusals')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};
