<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('readings', function (Blueprint $table): void {
            // Solo per Lidarr: l'ultima lettura è fallita perché rifiuta la chiave, non perché è spento (S-DOW-26).
            $table->boolean('is_key_refused')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('readings', function (Blueprint $table): void {
            $table->dropColumn('is_key_refused');
        });
    }
};
