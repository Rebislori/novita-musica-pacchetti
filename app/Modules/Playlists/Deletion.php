<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Override;

/**
 * Un disco che una faccina triste ha portato in «Da cancellare», finché non è salvo o cancellato (D-0018). Uno che ce lo
 * ha messo il proprietario a mano qui non c'è, e non si cancella (S-PLA-24).
 *
 * @property-read LibraryAlbum $album
 * @property-read CarbonImmutable $created_at quando si è vista la prima faccina
 * @property list<int>|null $files
 */
final class Deletion extends Model
{
    /** Sette giorni interi: si cancella dall'ottavo (S-PLA-26). */
    private const int DAYS = 8;

    protected $attributes = ['has_appeared' => false, 'due_on' => null, 'stuck_on' => null, 'stuck_since' => null, 'started_at' => null, 'files' => null, 'has_begun' => false, 'deleted_at' => null];

    protected $fillable = ['library_album_id', 'face_at'];

    /** @return Builder<self> quelli non ancora cancellati, dal più vicino */
    public static function open(): Builder
    {
        return self::query()->with('album.tracks', 'album.placements.playlist', 'album.placements.placedTracks')
            ->whereNull('deleted_at')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id');
    }

    /** @return Collection<int, self> quelli da cancellare adesso: prima quelli rimasti a metà */
    public static function due(CarbonImmutable $now): Collection
    {
        return self::open()->where('due_on', '<=', $now->toDateString())->get()->sortBy(fn (self $deletion): bool => $deletion->started_at === null)->values();
    }

    /** Dopo che si è scritto nelle playlist: di chi c'è intero i giorni corrono, degli altri no (S-PLA-24, S-PLA-26). */
    public static function countDays(CarbonImmutable $now): void
    {
        foreach (self::open()->whereNull('started_at')->get() as $deletion) {
            $deletion->countDay($now);
        }
    }

    /** Lidarr non risponde proprio quando toccava a loro. */
    public static function stickDue(CarbonImmutable $now): void
    {
        foreach (self::due($now) as $deletion) {
            $deletion->stickOn(Obstacle::LidarrSilent, $now);
        }
    }

    /** I file sono altri, o il programma è stato fermo: i sette giorni si rifanno (S-PLA-31). */
    public static function restart(?LibraryAlbum $album = null): void
    {
        self::query()->whereNull('started_at')->when($album, fn (Builder $deletion) => $deletion->where('library_album_id', $album?->id))->update(['due_on' => null]);
    }

    /** Una cancellazione rimasta a metà torna all'inizio: prima Plex ritrova i file rimasti, poi i giorni si rifanno (S-PLA-31). */
    public function startAgain(CarbonImmutable $now): void
    {
        DB::transaction(function () use ($now): void {
            $this->album->waiting_since ??= $now->utc();
            $this->album->save();
            [$this->started_at, $this->files, $this->due_on, $this->stuck_on, $this->stuck_since] = [null, null, null, null, null];
            $this->save();
        });
    }

    /** @return BelongsTo<LibraryAlbum, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(LibraryAlbum::class, 'library_album_id');
    }

    /** I suoi brani in «Da cancellare», anche quelli che non ci devono stare più. */
    public function placement(): ?Placement
    {
        return $this->album->placements->first(fn (Placement $placement): bool => $placement->playlist->kind === PlaylistKind::AlbumsToDelete);
    }

    /** Il proprietario ne ha tolto almeno un brano dalla playlist (S-PLA-27). */
    public function isTakenOut(): bool
    {
        return $this->placement()?->placedTracks->contains('is_wanted', false) !== false;
    }

    /** Cosa lo ferma, e da quando: nel log una riga sola, non una a ogni giro. */
    public function stickOn(Obstacle $obstacle, CarbonImmutable $now, string $detail = ''): void
    {
        if ($this->stuck_on !== $obstacle) {
            Log::warning(trim(__('playlists.log_stuck', ['title' => $this->album->title, 'artist' => $this->album->artist, 'reason' => $obstacle->reason()]).' '.$detail));
        }

        $this->stuck_on = $obstacle;
        $this->stuck_since ??= $now->utc();
        $this->save();
    }

    private function countDay(CarbonImmutable $now): void
    {
        $placed = $this->placement()?->placedTracks->whereNotNull('placed_as')->pluck('placed_as', 'library_track_id') ?? collect();
        $tracks = $this->album->tracksInPlex();
        $isWhole = $this->album->waiting_since === null && $tracks->isNotEmpty() && $tracks->every(fn (LibraryTrack $track): bool => $placed->get($track->id) === $track->plex_id);
        $this->has_appeared = $this->has_appeared || $placed->isNotEmpty();

        if (! $isWhole) {
            $this->due_on = null;
            $this->stickOn(Obstacle::Incomplete, $now);

            return;
        }

        $this->due_on ??= $now->addDays(self::DAYS)->toDateString();

        // Ciò che lo fermava prima non conta più: al suo giorno si riguarda.
        if ($this->due_on > $now->toDateString()) {
            [$this->stuck_on, $this->stuck_since] = [null, null];
        }

        $this->save();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'face_at' => 'immutable_datetime', 'has_appeared' => 'boolean', 'stuck_on' => Obstacle::class, 'stuck_since' => 'immutable_datetime',
            'started_at' => 'immutable_datetime', 'files' => 'array', 'has_begun' => 'boolean', 'deleted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }
}
