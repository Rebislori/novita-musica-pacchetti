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
            // Cosa si legge sotto un album di «Scelti» (S-DOW-28): la frase, la sua data, e le ricerche finite. La
            // data non è più solo quella del ricontrollo.
            $table->rawColumn('note', "varchar check (note in ('unrecognised', 'unknown_to_lidarr', 'upcoming', 'searched', 'refusing', 'stalled', 'stopped', 'gone', 'refused', 'failed'))")->nullable();
            $table->integer('searches')->default(0);
            $table->renameColumn('recheck_on', 'note_on');
        });

        // «Fermo in Lidarr» diventa una delle frasi. Qui non si perde niente: prima dei Download nessuno la scriveva.
        Schema::table('albums', fn (Blueprint $table) => $table->dropColumn('is_stalled'));
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table): void {
            $table->boolean('is_stalled')->default(false);
            $table->renameColumn('note_on', 'recheck_on');
        });
        Schema::table('albums', fn (Blueprint $table) => $table->dropColumn(['note', 'searches']));
    }
};
