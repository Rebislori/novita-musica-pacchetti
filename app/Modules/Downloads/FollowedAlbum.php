<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\Album;
use App\Modules\Inbox\AlbumStatus;
use App\Modules\Inbox\Inbox;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Override;

/**
 * Un album consegnato a Lidarr, con le regole delle sue ricerche: quando si cerca, quante volte, e quando si
 * smette. Due album della lista che nel catalogo sono lo stesso ne hanno uno solo (S-DOW-02).
 */
final class FollowedAlbum extends Model
{
    /** Chi ne aspetta lo stato: gli album della lista, e il disco che completa un artista (S-PLA-19). */
    public const array AWAITED_BY = ['deliveries.album', 'discographyAlbum'];

    private const int DAYS_BETWEEN_SEARCHES = 3;

    protected $attributes = ['searches' => 0, 'asked_at' => null, 'is_queued' => false, 'ending' => null];

    protected $fillable = ['catalog_code', 'lidarr_id', 'counted_at', 'searches_from', 'next_search_on'];

    /** Le ricerche si contano da quando l'album è stato scelto, o da quando serve a completare un artista, chiunque le abbia chieste. */
    public static function of(LidarrAlbum $seen, CarbonImmutable $chosenAt, CarbonImmutable $now): self
    {
        $day = $chosenAt->setTimezone($now->getTimezone())->toDateString();

        return self::query()->firstOrCreate(['catalog_code' => $seen->code], ['lidarr_id' => $seen->id, 'counted_at' => $chosenAt->utc(), 'searches_from' => $day, 'next_search_on' => $day]);
    }

    public static function withCode(string $code): ?self
    {
        return self::query()->with(self::AWAITED_BY)->firstWhere('catalog_code', $code);
    }

    /**
     * @return Collection<int, self> quelli di cui si legge lo stato: non gli scaricati né i tolti dalla lista (S-DOW-11); un
     *                               disco che completa un artista, finché non arriva o non si trova (S-PLA-19)
     */
    public static function toRead(): Collection
    {
        return self::query()->with(self::AWAITED_BY)
            ->whereHas('deliveries.album', fn (Builder $album) => $album->where('is_removed', false)->whereNot('status', AlbumStatus::Downloaded))
            ->orWhereHas('discographyAlbum', fn (Builder $album) => $album->whereNotIn('status', [AlbumStatus::Downloaded, AlbumStatus::NotFound]))->get();
    }

    /** @return HasMany<Delivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /** @return HasOne<DiscographyAlbum, $this> */
    public function discographyAlbum(): HasOne
    {
        return $this->hasOne(DiscographyAlbum::class);
    }

    /** Lo stesso numero può essere di un altro album, dopo una copia ripristinata; il codice cambia se MusicBrainz unisce due voci (S-DOW-13). */
    public function isSame(LidarrAlbum $seen): bool
    {
        return $seen->code === $this->catalog_code
            || $this->deliveries->contains(fn (Delivery $delivery): bool => $delivery->album->isNamed($seen->artist, $seen->title));
    }

    /** Ciò che Lidarr ne dice adesso. */
    public function see(LidarrAlbum $seen, bool $isQueued, ?DownloadEnd $end, CarbonImmutable $now): void
    {
        $this->lidarr_id = $seen->id;
        $this->countSearch($seen, $now);
        $this->plan($seen->releasedOn ?? '', $now->toDateString());

        // In coda si vede anche se lo aveva fermato: è ripartito.
        $this->ending = match (true) {
            $isQueued => null,
            ! $seen->isMonitored, $this->ending === DownloadEnd::Stopped => DownloadEnd::Stopped,
            default => $end ?? $this->ending,
        };
        $this->is_queued = $isQueued;
    }

    /** Tocca a lui, e la ricerca di prima è finita o si è persa: un giorno basta (S-DOW-10, S-DOW-12). */
    public function needsSearch(CarbonImmutable $now): bool
    {
        return $this->hasSearchesLeft() && ! $this->isStopped() && ! $this->is_queued
            && $this->next_search_on <= $now->toDateString()
            && ($this->asked_at === null || $this->asked_at <= $now->subDay());
    }

    /** Lo ha fermato il proprietario, o così sembra: non si cerca più (S-DOW-27). */
    public function isStopped(): bool
    {
        return in_array($this->ending, [DownloadEnd::Stopped, DownloadEnd::Vanished], true);
    }

    /** È in Lidarr da un giorno: abbastanza per aver letto dal catalogo quali brani ha. */
    public function hasSettled(CarbonImmutable $now): bool
    {
        return $this->created_at <= $now->subDay();
    }

    public function hasSearchesLeft(): bool
    {
        return $this->searches < Inbox::SEARCHES;
    }

    /** Una ricerca finita, di chiunque: prima dell'uscita non conta (S-DOW-10). */
    private function countSearch(LidarrAlbum $seen, CarbonImmutable $now): void
    {
        if ($seen->lastSearchAt === null || $seen->lastSearchAt <= $this->counted_at) {
            return;
        }

        $this->counted_at = $seen->lastSearchAt->utc();
        $this->asked_at = null;
        $day = $seen->lastSearchAt->setTimezone($now->getTimezone());

        if ($this->hasSearchesLeft() && $this->searches_from <= $day->toDateString()) {
            $this->searches++;
            $this->next_search_on = $day->addDays(self::DAYS_BETWEEN_SEARCHES)->toDateString();

            if ($this->ending === DownloadEnd::Failed) {
                $this->ending = null;
            }
        }
    }

    /** Si comincia oggi, o il giorno in cui esce; se l'uscita si sposta più avanti si ricomincia da lì (S-DOW-10). */
    private function plan(string $releasedOn, string $today): void
    {
        $isUntouched = $this->searches === 0 && $this->asked_at === null;

        if ($isUntouched || $releasedOn > $this->searches_from) {
            $this->searches = 0;
            $this->asked_at = null;
            $this->searches_from = $this->next_search_on = max($today, $releasedOn);
        }
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'searches' => 'integer',
            'counted_at' => 'immutable_datetime',
            'asked_at' => 'immutable_datetime',
            'is_queued' => 'boolean',
            'ending' => DownloadEnd::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
