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
            // Solo per Lidarr: risponde, ma non ha più nessuno degli album da seguire (S-DOW-13).
            $table->boolean('are_albums_gone')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('readings', function (Blueprint $table): void {
            $table->dropColumn('are_albums_gone');
        });
    }
};
