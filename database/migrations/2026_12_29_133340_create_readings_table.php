<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('readings', function (Blueprint $table): void {
            // Il nome del sito, oppure Lidarr: di ognuno si ricorda solo come è andata l'ultima volta (S-LIS-14, S-LIS-17).
            $table->string('origin')->primary();
            $table->dateTime('succeeded_at')->nullable();
            // Quante letture di fila sono fallite, e da quando.
            $table->unsignedInteger('failures')->default(0);
            $table->dateTime('failing_since')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readings');
    }
};
