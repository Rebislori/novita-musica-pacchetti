<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un album in una playlist, o che ci è stato.
 *
 * @property-read LibraryAlbum $album
 * @property-read Playlist $playlist
 * @property-read Collection<int, PlacedTrack> $placedTracks
 */
final class Placement extends Model
{
    protected $fillable = ['library_album_id'];

    /** @return BelongsTo<LibraryAlbum, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(LibraryAlbum::class, 'library_album_id');
    }

    /** @return BelongsTo<Playlist, $this> */
    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    /** @return HasMany<PlacedTrack, $this> */
    public function placedTracks(): HasMany
    {
        return $this->hasMany(PlacedTrack::class);
    }

    /** @return Builder<self> quelli che Plex ha preso, o da cui l'album è già uscito: non quelli che aspettano ancora di entrarci */
    public static function settledIn(PlaylistKind $kind): Builder
    {
        return self::query()->whereRelation('playlist', 'kind', $kind)->where(fn (Builder $placement) => $placement
            ->whereHas('placedTracks', fn (Builder $track) => $track->whereNotNull('placed_as'))
            ->orWhereDoesntHave('placedTracks', fn (Builder $track) => $track->where('is_wanted', true)));
    }

    /** Ci mette tutto l'album. Se c'è già, solo i brani che l'edizione di prima non aveva; se ne è uscito, niente (S-PLA-09). */
    public function addAlbum(LibraryAlbum $album): void
    {
        $placed = $this->loadMissing('placedTracks')->placedTracks;

        if ($placed->isEmpty() || $placed->contains('is_wanted', true)) {
            $this->add($album->tracksInPlex()->whereNotIn('id', $placed->pluck('library_track_id')));
        }
    }

    /** @param Collection<int, LibraryTrack> $tracks */
    public function add(Collection $tracks): void
    {
        $this->placedTracks()->createMany($tracks->map(fn (LibraryTrack $track): array => ['library_track_id' => $track->id]));
    }
}
