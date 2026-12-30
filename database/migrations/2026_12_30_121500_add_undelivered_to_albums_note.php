<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string BEFORE = "'unrecognised', 'unknown_to_lidarr', 'upcoming', 'searched', 'refusing', 'stalled', 'stopped', 'gone', 'refused', 'failed'";

    public function up(): void
    {
        $this->allow("'undelivered', ".self::BEFORE);

        // Gli album già scelti che Lidarr non ha: senza, resterebbero senza la frase finché non arrivano (S-DOW-28).
        DB::table('albums')->where('status', 'searching')->whereNull('note')
            ->whereNotExists(fn (Builder $delivery) => $delivery->from('deliveries')->whereColumn('album_id', 'albums.id')->whereNotNull('followed_album_id'))
            ->update(['note' => 'undelivered']);
    }

    public function down(): void
    {
        DB::table('albums')->where('note', 'undelivered')->update(['note' => null]);
        $this->allow(self::BEFORE);
    }

    /** SQLite non cambia un controllo che c'è già: la colonna si rifà, con le stesse frasi dentro. */
    private function allow(string $notes): void
    {
        Schema::table('albums', function (Blueprint $table) use ($notes): void {
            $table->renameColumn('note', 'old_note');
            $table->rawColumn('note', "varchar check (note in ({$notes}))")->nullable();
        });
        DB::table('albums')->update(['note' => DB::raw('old_note')]);
        Schema::table('albums', fn (Blueprint $table) => $table->dropColumn('old_note'));
    }
};
