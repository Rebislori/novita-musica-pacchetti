<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('judged_artists', function (Blueprint $table): void {
            $table->id();
            // Un artista entra una volta sola (S-PLA-22).
            $table->string('artist_code')->unique();
            // Falso se il cuore ce l'aveva già: si scaricano solo i dischi che mancano (S-PLA-21).
            $table->boolean('has_entered');
            // Ha preso il cuore, o lo ha tolto il proprietario: ciò che arriva da lì in poi resta in libreria.
            $table->boolean('has_left')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judged_artists');
    }
};
