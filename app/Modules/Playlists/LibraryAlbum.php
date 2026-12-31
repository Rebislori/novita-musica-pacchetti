<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Downloads\LidarrAlbum;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Override;

/**
 * Un album della libreria che è passato, o può passare, da una playlist.
 *
 * @property-read Collection<int, LibraryTrack> $tracks
 * @property-read Collection<int, Placement> $placements
 * @property-read Deletion|null $deletion
 */
final class LibraryAlbum extends Model
{
    /** Il codice che MusicBrainz dà ad «artisti vari»: una raccolta non ha un artista (S-PLA-18). */
    public const string VARIOUS_ARTISTS = '89ad4ac3-39f7-470e-963a-56509c546377';

    protected $attributes = ['arrived_at' => null, 'leaves_on' => null, 'downloaded_at' => null, 'waiting_since' => null, 'gestures_spent_at' => null];

    protected $fillable = ['catalog_code', 'lidarr_id', 'artist_code', 'artist', 'title', 'released_on'];

    /** La sua riga, o una nuova non ancora salvata, con ciò che Lidarr ne dice adesso. */
    public static function of(LidarrAlbum $album): self
    {
        return self::query()->firstOrNew(['catalog_code' => $album->code])->fill([
            'lidarr_id' => $album->id, 'artist_code' => $album->artistCode, 'artist' => $album->artist,
            'title' => $album->title, 'released_on' => $album->releasedOn,
        ]);
    }

    /** @return Builder<self> quelli che sono, o sono stati, in quella playlist */
    public static function everIn(PlaylistKind $kind): Builder
    {
        return self::query()->whereHas('placements.playlist', fn (Builder $playlist) => $playlist->where('kind', $kind));
    }

    /** @return HasMany<LibraryTrack, $this> */
    public function tracks(): HasMany
    {
        return $this->hasMany(LibraryTrack::class);
    }

    /** @return Collection<int, LibraryTrack> i brani di cui adesso Plex ha il file */
    public function tracksInPlex(): Collection
    {
        return $this->tracks->whereNotNull('plex_id');
    }

    /** @return HasMany<Placement, $this> */
    public function placements(): HasMany
    {
        return $this->hasMany(Placement::class);
    }

    /** @return HasOne<Deletion, $this> se una faccina triste lo ha portato in «Da cancellare» */
    public function deletion(): HasOne
    {
        return $this->hasOne(Deletion::class);
    }

    /** @return Builder<self> tutti tranne quelli che Lidarr sta cancellando: se i loro file spariscono è perché si è chiesto (S-PLA-29) */
    public static function kept(): Builder
    {
        return self::query()->whereDoesntHave('deletion', fn (Builder $deletion) => $deletion->whereNotNull('started_at'));
    }

    /** I suoi brani escono da «Novità» dopo un mese dal giorno in cui è arrivato, contato come nella lista (S-PLA-04, S-LIS-07). */
    public function arrive(CarbonImmutable $at, CarbonImmutable $now): void
    {
        $this->arrived_at = $at->utc();
        $this->leaves_on = $at->setTimezone($now->getTimezone())->addMonthNoOverflow()->toDateString();
    }

    /** @return Builder<self> quelli di «Novità» a cui il mese non è finito */
    public static function stillNew(CarbonImmutable $now): Builder
    {
        return self::everIn(PlaylistKind::Samples)->where('leaves_on', '>', $now->toDateString());
    }

    public function isNew(CarbonImmutable $now): bool
    {
        return $this->leaves_on !== null && $this->leaves_on > $now->toDateString();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'lidarr_id' => 'integer', 'arrived_at' => 'immutable_datetime', 'downloaded_at' => 'immutable_datetime',
            'waiting_since' => 'immutable_datetime', 'gestures_spent_at' => 'immutable_datetime',
        ];
    }
}
