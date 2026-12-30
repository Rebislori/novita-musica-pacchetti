<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use App\Support\LocalClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * La lettura del giorno di un sito: quando comincia, quando si riprova e da
 * quale giorno si leggono gli articoli. Vale per il giorno in cui è cominciata,
 * anche se finisce dopo mezzanotte (S-SIT-01). Le ore in arrivo sono italiane.
 */
final class DailyReading extends Model
{
    private const int START_HOUR = 6;

    private const int MAX_ATTEMPTS = 3;

    private const int MINUTES_BETWEEN_ATTEMPTS = 30;

    /** La prima lettura prende tutto il 2026 (D-0012). */
    private const string FIRST_DAY = '2026-01-01';

    /** Così si vede anche un voto corretto in questi giorni (S-SIT-02). */
    private const int DAYS_READ_AGAIN = 7;

    public $incrementing = false;

    protected $primaryKey = 'source';

    protected $keyType = 'string';

    protected $attributes = ['day' => null, 'succeeded_on' => null, 'attempts' => 0, 'next_attempt_at' => null];

    protected $fillable = ['source'];

    public static function of(string $source): self
    {
        return self::query()->firstOrNew(['source' => $source]);
    }

    /** È ora di leggere: è cominciato un giorno nuovo, o la lettura di prima non è finita e il suo momento è arrivato. */
    public function isDue(CarbonImmutable $now): bool
    {
        return $this->isNewDay($now) || ($this->next_attempt_at !== null && $this->next_attempt_at <= $now);
    }

    /**
     * Finché il tentativo non finisce il prossimo è «adesso»: spento a metà, alla riaccensione si ricomincia da
     * capo. Conta da quando comincia: se il programma morisse ogni volta, il sito si chiederebbe a ogni minuto.
     *
     * @return bool falso se i tre tentativi del giorno sono già cominciati, e l'ultimo è rimasto a metà
     */
    public function begin(CarbonImmutable $now): bool
    {
        if ($this->isNewDay($now)) {
            $this->day = $now->toDateString();
            $this->attempts = 0;
        }

        if ($this->attempts === self::MAX_ATTEMPTS) {
            return false;
        }

        $this->attempts++;
        $this->next_attempt_at = $now->utc();
        $this->save();

        return true;
    }

    public function succeed(): void
    {
        $this->succeeded_on = $this->day;
        $this->next_attempt_at = null;
        $this->save();
    }

    /** Si riprova mezz'ora dopo l'inizio di questo tentativo; dopo il terzo la lettura del giorno è finita (S-SIT-13). */
    public function fail(): void
    {
        $this->next_attempt_at = $this->attempts < self::MAX_ATTEMPTS ? $this->next_attempt_at?->addMinutes(self::MINUTES_BETWEEN_ATTEMPTS) : null;
        $this->save();
    }

    public function isOver(): bool
    {
        return $this->next_attempt_at === null;
    }

    /** Il primo giorno di cui si leggono gli articoli (S-SIT-02). */
    public function since(): CarbonImmutable
    {
        if ($this->succeeded_on === null) {
            return LocalClock::day(self::FIRST_DAY);
        }

        $week = $this->today()->subDays(self::DAYS_READ_AGAIN);

        return $this->monthAgo()->max($week->min(LocalClock::day($this->succeeded_on)));
    }

    /** Più indietro non si va, tranne la prima volta (S-SIT-02), e fin qui si cerca almeno una recensione (S-SIT-13). */
    public function monthAgo(): CarbonImmutable
    {
        return $this->today()->subMonthNoOverflow();
    }

    private function today(): CarbonImmutable
    {
        return LocalClock::day((string) $this->day);
    }

    private function isNewDay(CarbonImmutable $now): bool
    {
        return $now->hour >= self::START_HOUR && $this->day !== $now->toDateString();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return ['attempts' => 'integer', 'next_attempt_at' => 'immutable_datetime'];
    }
}
