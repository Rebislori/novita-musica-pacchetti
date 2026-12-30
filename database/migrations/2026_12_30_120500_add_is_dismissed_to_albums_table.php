<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('albums', function (Blueprint $table): void {
            // Il «No» di «Da scegliere» (S-LIS-21). Un album scelto non può esserlo.
            $table->rawColumn('is_dismissed', 'tinyint(1) check (is_dismissed = 0 or chosen_at is null)')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table): void {
            $table->dropColumn('is_dismissed');
        });
    }
};
