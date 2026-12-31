<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\AlbumStatus;
use App\Modules\Inbox\StatusNote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * Un disco che manca a un artista, da far scaricare senza che il proprietario lo abbia scelto uno per uno (D-0017). In
 * «Scelti» non compare: il suo stato serve solo a sapere quando tocca al prossimo.
 */
final class DiscographyAlbum extends Model
{
    protected $attributes = ['followed_album_id' => null, 'status' => null, 'is_stalled' => false, 'due_on' => null];

    protected $fillable = ['catalog_code', 'lidarr_id', 'title'];

    /** @return Builder<self> quelli che occupano un posto: finché non arrivano o non si trovano, non se ne chiedono altri */
    public static function underway(): Builder
    {
        return self::query()->whereIn('status', [AlbumStatus::Searching, AlbumStatus::Downloading]);
    }

    /** @return Builder<self> quelli mai chiesti, dal primo della lista dell'artista */
    public static function waiting(CarbonImmutable $now): Builder
    {
        return self::query()->whereNull('status')->oldest('id')
            ->where(fn (Builder $album) => $album->whereNull('due_on')->orWhere('due_on', '<=', $now->toDateString()));
    }

    /** @return BelongsTo<FollowedAlbum, $this> */
    public function followedAlbum(): BelongsTo
    {
        return $this->belongsTo(FollowedAlbum::class);
    }

    public function record(AlbumStatus $status, ?StatusNote $note = null): void
    {
        $this->status = $status;
        $this->is_stalled = $note === StatusNote::Stalled;
        $this->save();
    }

    /** Lidarr oggi non lo vuole: intanto gli altri vanno avanti. */
    public function postpone(CarbonImmutable $now): void
    {
        $this->due_on = $now->addDay()->toDateString();
        $this->save();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['lidarr_id' => 'integer', 'status' => AlbumStatus::class, 'is_stalled' => 'boolean', 'created_at' => 'immutable_datetime'];
    }
}
