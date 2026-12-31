<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * Un brano in una playlist: se ci deve stare, e con quale numero di Plex c'è davvero. I due dati sono separati apposta:
 * se Plex si spegne a metà, dalla differenza si sa cosa resta da fare (S-PLA-16).
 *
 * @property-read LibraryTrack $track
 * @property-read Placement $placement
 */
final class PlacedTrack extends Model
{
    protected $attributes = ['is_wanted' => true, 'placed_as' => null];

    protected $fillable = ['library_track_id', 'is_wanted'];

    /** @return Builder<self> quelli che adesso devono stare in quella playlist */
    public static function wantedIn(PlaylistKind $kind): Builder
    {
        return self::query()->where('is_wanted', true)->whereRelation('placement.playlist', 'kind', $kind);
    }

    /** @return BelongsTo<LibraryTrack, $this> */
    public function track(): BelongsTo
    {
        return $this->belongsTo(LibraryTrack::class, 'library_track_id');
    }

    /** @return BelongsTo<Placement, $this> */
    public function placement(): BelongsTo
    {
        return $this->belongsTo(Placement::class);
    }

    /** Con quale numero deve stare nella playlist; niente se non ci deve stare, o se Plex ora non ha il file. */
    public function target(): ?int
    {
        return $this->is_wanted ? $this->track->plex_id : null;
    }

    /** Il file è stato cancellato: in Plex non ha più un numero, e non va cercato (S-PLA-29). */
    public function loseFile(): void
    {
        $this->track->plex_id = null;
        $this->track->save();
        $this->placed_as = null;
        $this->save();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['is_wanted' => 'boolean', 'placed_as' => 'integer'];
    }
}
