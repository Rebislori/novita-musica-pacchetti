<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string BEFORE = "'samples', 'hearted_albums', 'artists_to_judge'";

    public function up(): void
    {
        $this->allow(self::BEFORE.", 'albums_to_delete'");

        Schema::table('playlists', function (Blueprint $table): void {
            // Solo di «Da cancellare»: l'ultimo giro, e l'ultima volta che il programma è tornato dopo essere stato fermo,
            // o con una copia di prima (S-PLA-31).
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('restarted_at')->nullable();
        });
    }

    public function down(): void
    {
        $toDelete = DB::table('playlists')->where('kind', 'albums_to_delete');
        DB::table('placements')->whereIn('playlist_id', $toDelete->clone()->select('id'))->delete();
        $toDelete->delete();
        Schema::table('playlists', fn (Blueprint $table) => $table->dropColumn(['checked_at', 'restarted_at']));
        $this->allow(self::BEFORE);
    }

    /** SQLite non cambia un controllo che c'è già: la colonna si rifà, con le stesse playlist dentro. */
    private function allow(string $kinds): void
    {
        Schema::table('playlists', function (Blueprint $table) use ($kinds): void {
            $table->dropUnique(['kind']);
            $table->renameColumn('kind', 'old_kind');
            $table->rawColumn('kind', "varchar check (kind in ({$kinds}))")->nullable();
        });
        DB::table('playlists')->update(['kind' => DB::raw('old_kind')]);
        Schema::table('playlists', function (Blueprint $table): void {
            $table->dropColumn('old_kind');
            $table->unique('kind');
        });
    }
};
