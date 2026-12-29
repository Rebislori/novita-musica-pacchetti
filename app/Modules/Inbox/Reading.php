<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Override;

/** Com'è andata l'ultima lettura di un sito, o di Lidarr (S-LIS-14, S-LIS-17). */
final class Reading extends Model
{
    /** L'unico che non è un sito. */
    public const string LIDARR = 'Lidarr';

    /** Un sito che manca una volta sola non è una notizia. */
    private const int FAILURES_TO_TELL = 2;

    public $incrementing = false;

    protected $primaryKey = 'origin';

    protected $keyType = 'string';

    protected $attributes = ['succeeded_at' => null, 'failures' => 0, 'failing_since' => null];

    protected $fillable = ['origin'];

    /** @return Collection<int, self> */
    public static function ofSites(): Collection
    {
        return self::query()->whereKeyNot(self::LIDARR)->orderBy('origin')->get();
    }

    public static function ofLidarr(): self
    {
        return self::query()->firstOrNew(['origin' => self::LIDARR]);
    }

    public function record(bool $succeeded, CarbonImmutable $now): void
    {
        if ($succeeded) {
            $this->succeeded_at = $now->utc();
            $this->failures = 0;
            $this->failing_since = null;
        } else {
            $this->failures++;
            $this->failing_since ??= $now->utc();
        }

        $this->save();
    }

    public function isFailing(): bool
    {
        return $this->failures > 0;
    }

    public function isWorthTelling(): bool
    {
        return $this->failures >= self::FAILURES_TO_TELL;
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['succeeded_at' => 'immutable_datetime', 'failures' => 'integer', 'failing_since' => 'immutable_datetime'];
    }
}
