<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Modules\Inbox\Album;
use App\Support\LocalClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * La consegna di un album scelto: a che punto è finché Lidarr non lo ha, e quando si riprova. Nasce al primo
 * tentativo; chi non ce l'ha non è ancora stato consegnato.
 *
 * @property-read Album $album
 */
final class Delivery extends Model
{
    /** Uno al giorno, poi l'album è «Non trovato» (S-DOW-16). */
    private const int MAX_REFUSALS = 7;

    protected $attributes = ['followed_album_id' => null, 'tried_at' => null, 'due_on' => null, 'pending_since' => null, 'refusals' => 0];

    protected $fillable = ['album_id'];

    /**
     * La prossima di questo giro: prima chi non è mai stato provato, dal primo scelto (S-DOW-01), poi chi aspetta da
     * più tempo. Si segna provata prima di provare: così un album che dà errore non sta mai davanti agli altri.
     */
    public static function next(CarbonImmutable $now): ?self
    {
        $notNow = self::query()->select('album_id')->where(fn (Builder $delivery) => $delivery
            ->whereNull('due_on')->orWhere('due_on', '>', $now->toDateString())->orWhere('tried_at', '>=', $now->utc()));
        $triedAt = self::query()->select('tried_at')->whereColumn('album_id', 'albums.id');
        $album = Album::readyForLidarr($now)->whereNotIn('id', $notNow)->orderBy($triedAt)->oldest('chosen_at')->oldest('id')->first();

        if ($album === null) {
            return null;
        }

        $delivery = self::query()->firstOrNew(['album_id' => $album->id])->setRelation('album', $album);
        $delivery->tried_at = $now->utc();
        $delivery->due_on ??= $now->toDateString();
        $delivery->save();

        return $delivery;
    }

    /** @return Collection<int, self> quelle di album scelti che Lidarr non ha, ma che il proprietario può aggiungere da lì (S-DOW-25) */
    public static function withoutLidarr(): Collection
    {
        return self::query()->with('album')->whereNull('followed_album_id')
            ->whereHas('album', fn (Builder $album) => $album->whereNotNull('chosen_at')->where('is_removed', false))->get();
    }

    /** @return BelongsTo<Album, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    /** Lidarr lo ha: da qui non si riprova più. */
    public function complete(FollowedAlbum $followed): void
    {
        $this->followed_album_id = $followed->id;
        $this->due_on = null;
        $this->save();
    }

    /** Nello stesso giorno del mese in cui è andato «In attesa», o nell'ultimo se il mese è più corto (S-DOW-06). */
    public function recheckNextMonth(CarbonImmutable $now): CarbonImmutable
    {
        $since = LocalClock::day($this->pending_since ??= $now->toDateString());
        $months = 1;

        while ($since->addMonthsNoOverflow($months)->lte($now)) {
            $months++;
        }

        return $this->retryOn($since->addMonthsNoOverflow($months));
    }

    public function recheckTomorrow(CarbonImmutable $now): CarbonImmutable
    {
        $this->pending_since ??= $now->toDateString();

        return $this->retryOn($now->addDay()->startOfDay());
    }

    /** @return CarbonImmutable|null l'ultimo giorno in cui si riprova, o niente se era già l'ultima volta (S-DOW-16) */
    public function refuse(CarbonImmutable $now): ?CarbonImmutable
    {
        $this->refusals++;
        $left = self::MAX_REFUSALS - $this->refusals;
        $this->due_on = $left === 0 ? null : $now->addDay()->toDateString();
        $this->save();

        return $left === 0 ? null : $now->addDays($left);
    }

    /** Domani, senza contarlo come un rifiuto; se Lidarr lo ha già, ci pensano le letture. */
    public function postpone(CarbonImmutable $now): void
    {
        if ($this->followed_album_id === null) {
            $this->retryOn($now->addDay());
        }
    }

    /** Al primo rifiuto non si dice niente: spesso il giorno dopo passa (S-DOW-16). */
    public function isRefusalWorthTelling(): bool
    {
        return $this->refusals > 1;
    }

    private function retryOn(CarbonImmutable $day): CarbonImmutable
    {
        $this->due_on = $day->toDateString();
        $this->save();

        return $day;
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['tried_at' => 'immutable_datetime', 'refusals' => 'integer'];
    }
}
