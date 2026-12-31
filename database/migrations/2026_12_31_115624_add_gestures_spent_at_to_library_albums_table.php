<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cuori e faccine fino a qui hanno già avuto il loro effetto, o non devono averne (S-PLA-27, S-PLA-31, S-PLA-32).
        Schema::table('library_albums', fn (Blueprint $table) => $table->timestamp('gestures_spent_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('library_albums', fn (Blueprint $table) => $table->dropColumn('gestures_spent_at'));
    }
};
