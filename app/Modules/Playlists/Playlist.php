<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Collection as Items;
use Illuminate\Support\Facades\DB;
use Override;

/**
 * Una playlist del programma. In Plex la si riconosce dal numero, non dal nome (S-PLA-15).
 *
 * @property PlaylistKind $kind
 */
final class Playlist extends Model
{
    protected $attributes = ['plex_id' => null, 'server' => '', 'checked_at' => null, 'restarted_at' => null];

    protected $fillable = ['kind'];

    public static function of(PlaylistKind $kind): self
    {
        return self::query()->firstOrCreate(['kind' => $kind]);
    }

    /** @return HasMany<Placement, $this> */
    public function placements(): HasMany
    {
        return $this->hasMany(Placement::class);
    }

    /** @return HasManyThrough<PlacedTrack, Placement, $this> */
    public function placedTracks(): HasManyThrough
    {
        return $this->hasManyThrough(PlacedTrack::class, Placement::class);
    }

    /** L'album ci entra; se c'è già stato non cambia niente (S-PLA-06). */
    public function admit(LibraryAlbum $album): Placement
    {
        return $this->placements()->firstOrCreate(['library_album_id' => $album->id]);
    }

    /** Ci entra intero e in fondo, anche se c'è già stato: solo dopo un gesto nuovo del proprietario (S-PLA-25, S-PLA-27). */
    public function takeAgain(LibraryAlbum $album): void
    {
        // Con una riga nuova. I brani che in Plex ci sono ancora si riconoscono dal numero.
        $this->placements()->where('library_album_id', $album->id)->delete();
        $this->admit($album)->add($album->tracksInPlex());
    }

    /** @return Collection<int, PlacedTrack> i brani che ci sono o ci devono essere, senza un ordine */
    public function currentTracks(): Collection
    {
        return $this->placedTracks()->with('track', 'placement.album')
            ->where(fn ($track) => $track->where('is_wanted', true)->orWhereNotNull('placed_as'))->get();
    }

    /**
     * L'ordine del programma: in «Novità» in cima l'album arrivato per ultimo (S-PLA-04), nelle altre in fondo ciò che
     * entra per ultimo, e di un artista i dischi dal più vecchio (S-PLA-18).
     *
     * @param  Collection<int, PlacedTrack>  $tracks
     * @return Items<int, PlacedTrack>
     */
    public function inOrder(Collection $tracks): Items
    {
        $artists = $this->kind === PlaylistKind::ArtistsToJudge ? JudgedArtist::query()->pluck('id', 'artist_code') : new Items;

        return $tracks->toBase()->sortBy(function (PlacedTrack $placed) use ($artists): array {
            $album = $placed->placement->album;
            $place = match ($this->kind) {
                PlaylistKind::Samples => [-(int) $album->arrived_at?->getTimestamp(), -$album->id],
                PlaylistKind::HeartedAlbums, PlaylistKind::AlbumsToDelete => [$placed->placement_id, 0],
                PlaylistKind::ArtistsToJudge => [$artists[$album->artist_code] ?? 0, $album->released_on ?? '9999', $album->id],
            };

            return [...$place, $placed->track->disc, $placed->track->number, $placed->id];
        })->values();
    }

    /** I brani dello stesso gruppo stanno vicini: quelli di un album, o in «Artisti da decidere» quelli di un artista. */
    public function groupOf(PlacedTrack $placed): string
    {
        return $this->kind === PlaylistKind::ArtistsToJudge ? $placed->placement->album->artist_code : (string) $placed->placement_id;
    }

    /**
     * Ciò che si è visto davvero nella playlist, dopo averci scritto (S-PLA-16).
     *
     * @param  Items<int, PlacedTrack>  $tracks
     * @param  array<int, int>  $places
     * @param  array<int, int>  $refused  i brani che Plex non ha lasciato togliere
     */
    public function confirm(Items $tracks, array $places, array $refused): void
    {
        DB::transaction(function () use ($tracks, $places, $refused): void {
            foreach ($tracks as $placed) {
                $target = $placed->target();

                if ($target !== null && isset($places[$target])) {
                    $placed->placed_as = $target;
                } elseif ($placed->placed_as !== $target && ! isset($refused[$placed->placed_as])) {
                    $placed->placed_as = null;
                }

                $placed->save();
            }
        });
    }

    /** Il proprietario l'ha cancellata: ciò che c'era non torna (S-PLA-08). */
    public function forget(): void
    {
        $this->plex_id = null;
        $this->save();
        PlacedTrack::query()->whereIn('placement_id', $this->placements()->select('id'))->update(['is_wanted' => false, 'placed_as' => null]);
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['kind' => PlaylistKind::class, 'plex_id' => 'integer', 'checked_at' => 'immutable_datetime', 'restarted_at' => 'immutable_datetime'];
    }
}
