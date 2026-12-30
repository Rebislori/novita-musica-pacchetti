<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Override;

/** Com'è andata l'ultima lettura di un sito, di Lidarr o di MusicBrainz (S-LIS-14, S-LIS-17, S-DOW-24). */
final class Reading extends Model
{
    /** Questi due non sono siti di recensioni. */
    public const string LIDARR = 'Lidarr';

    public const string MUSICBRAINZ = 'MusicBrainz';

    /** Con qualcosa da chiedergli si riprova ogni dieci minuti: se tace da più di così, nessuno gli chiede più niente. */
    private const int MINUTES_STILL_DOWN = 60;

    /** Due errori più lontani di così sono due guasti diversi. */
    private const int DAYS_OF_ONE_FAULT = 2;

    /** Un sito che manca una volta sola non è una notizia. */
    private const int FAILURES_TO_TELL = 2;

    public $incrementing = false;

    protected $primaryKey = 'origin';

    protected $keyType = 'string';

    protected $attributes = ['succeeded_at' => null, 'failures' => 0, 'failing_since' => null, 'is_key_refused' => false, 'are_albums_gone' => false];

    protected $fillable = ['origin'];

    /** @return Collection<int, self> */
    public static function ofSites(): Collection
    {
        return self::query()->whereKeyNot([self::LIDARR, self::MUSICBRAINZ])->orderBy('origin')->get();
    }

    /** Una riga vuota per chi non è mai stato letto. */
    public static function of(string $origin): self
    {
        return self::query()->firstOrNew(['origin' => $origin]);
    }

    public static function ofLidarr(): self
    {
        return self::of(self::LIDARR);
    }

    public static function ofMusicBrainz(): self
    {
        return self::of(self::MUSICBRAINZ);
    }

    /** I due perché valgono solo per Lidarr: Inbox::recordReading(). */
    public function record(bool $succeeded, CarbonImmutable $now, bool $isKeyRefused, bool $areAlbumsGone): void
    {
        $this->is_key_refused = $isKeyRefused;
        $this->are_albums_gone = $areAlbumsGone;

        if ($succeeded) {
            $this->succeeded_at = $now->utc();
            $this->failures = 0;
            $this->failing_since = null;
        } else {
            // A MusicBrainz si chiede solo quando serve: un guasto di mesi fa non dà la data a uno nuovo (S-DOW-24).
            if ($this->origin === self::MUSICBRAINZ && ! $this->hasFailedAfter($now->subDays(self::DAYS_OF_ONE_FAULT))) {
                $this->failing_since = null;
            }

            $this->failures++;
            $this->failing_since ??= $now->utc();
        }

        $this->save();
    }

    public function isFailing(): bool
    {
        return $this->failures > 0;
    }

    /** Lidarr si può usare, anche se non ha più i nostri album (S-DOW-13). */
    public function isUsable(): bool
    {
        return ! $this->isFailing() || $this->are_albums_gone;
    }

    /** L'ultima volta è andata male, e dopo questo momento. */
    public function hasFailedAfter(CarbonImmutable $moment): bool
    {
        return $this->isFailing() && $this->updated_at > $moment;
    }

    /** Se nessuno chiede più niente a MusicBrainz non si sa se è tornato: un guasto vecchio non è una notizia (S-DOW-24). */
    public function isDownForADay(CarbonImmutable $now): bool
    {
        return $this->failing_since !== null && $this->failing_since <= $now->subDay() && $this->hasFailedAfter($now->subMinutes(self::MINUTES_STILL_DOWN));
    }

    public function isWorthTelling(): bool
    {
        return $this->failures >= self::FAILURES_TO_TELL;
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'succeeded_at' => 'immutable_datetime',
            'failures' => 'integer',
            'failing_since' => 'immutable_datetime',
            'is_key_refused' => 'boolean',
            'are_albums_gone' => 'boolean',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
