<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;

/** Un artista di cui un album ha preso il cuore: succede una volta sola (S-PLA-22). */
final class JudgedArtist extends Model
{
    protected $attributes = ['has_left' => false];

    protected $fillable = ['artist_code', 'has_entered'];

    /** @return Builder<self> quelli che stanno in «Artisti da decidere» */
    public static function toJudge(): Builder
    {
        return self::query()->where('has_entered', true)->where('has_left', false);
    }

    public static function isToJudge(string $artistCode): bool
    {
        return self::toJudge()->where('artist_code', $artistCode)->exists();
    }

    /** Un artista è tolto quando nella playlist non resta nessun suo brano (S-PLA-22). */
    public static function dismissRemoved(): void
    {
        $there = PlacedTrack::wantedIn(PlaylistKind::ArtistsToJudge)->select('library_track_id');
        self::toJudge()->whereNotIn('artist_code', LibraryAlbum::query()->select('artist_code')->whereHas('tracks', fn (Builder $track) => $track->whereIn('id', $there)))
            ->update(['has_left' => true]);
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['has_entered' => 'boolean', 'has_left' => 'boolean'];
    }
}
