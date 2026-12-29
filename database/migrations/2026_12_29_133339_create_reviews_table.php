<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            // Un album si ricorda sempre (S-LIS-07): finché ha recensioni non si cancella.
            $table->foreignId('album_id')->constrained()->restrictOnDelete();
            $table->string('source');
            $table->text('url');
            // Da 0 a 5; vuoto se il sito non dà voti.
            $table->rawColumn('score', 'float check (score between 0 and 5)')->nullable();
            $table->timestamps();

            // Di ogni sito una recensione sola (S-LIS-04).
            $table->unique(['album_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
