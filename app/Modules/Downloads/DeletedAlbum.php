<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\Inbox;
use App\Support\LocalClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Override;

/** Un disco che Lidarr ha cancellato perché glielo ha chiesto il programma: per completare un artista non si riscarica (S-PLA-29). */
final class DeletedAlbum extends Model
{
    protected $fillable = ['catalog_code', 'artist', 'title', 'face_seen_at', 'deleted_at'];

    /** Da adesso è come se non ci fosse mai stato: se il proprietario lo riscarica, è un disco nuovo. */
    public static function record(string $code, string $artist, string $title, CarbonImmutable $faceSeenAt, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($code, $artist, $title, $faceSeenAt, $now): void {
            self::query()->updateOrCreate(['catalog_code' => $code], ['artist' => $artist, 'title' => $title, 'face_seen_at' => $faceSeenAt->utc(), 'deleted_at' => $now->utc()]);
            DiscographyAlbum::query()->where('catalog_code', $code)->delete();
            $chosen = FollowedAlbum::withCode($code)?->deliveries->map(fn (Delivery $delivery): int => $delivery->album->id)->all() ?? [];
            new Inbox()->discard($artist, $title, array_values($chosen));
            // Chi serviva solo a completare un artista non lo aspetta più nessuno.
            FollowedAlbum::query()->where('catalog_code', $code)->doesntHave('deliveries')->delete();
        });
    }

    /** Quanti in quel giorno italiano (S-PLA-32). */
    public static function countOn(CarbonImmutable $now): int
    {
        return self::query()->where('deleted_at', '>=', LocalClock::day($now->toDateString())->utc())->count();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['face_seen_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime'];
    }
}
