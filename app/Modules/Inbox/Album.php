<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Override;
use Symfony\Component\String\UnicodeString;

/**
 * Un album trovato nei siti, con le regole della lista: quando si vede in «Da
 * scegliere», per quanto, e cosa succede con «Scarica», con «No» e con lo swipe. Un
 * album non si cancella mai: nascosto, sparito, scartato o tolto, si ricorda.
 */
final class Album extends Model
{
    /** Per quanto si può annullare «Scarica»; Lidarr riceve l'album solo dopo (S-LIS-20). */
    private const int UNDO_SECONDS = 60;

    /** Da qui in su un voto è buono (D-0003). */
    private const float GOOD_SCORE = 3.5;

    protected $attributes = [
        'genre' => null, 'is_genre_guessed' => false, 'entered_on' => null, 'leaves_on' => null, 'chosen_at' => null, 'status' => null,
        'note' => null, 'note_on' => null, 'searches' => 0, 'is_removed' => false, 'is_dismissed' => false,
    ];

    protected $fillable = ['artist', 'title', 'artist_key', 'title_key'];

    /** Quello con quel nome, scritto così o in un altro modo; se non c'è, nasce (S-LIS-03). */
    public static function of(string $artist, string $title): self
    {
        return self::query()->firstOrCreate(['artist_key' => self::key($artist), 'title_key' => self::key($title)], ['artist' => $artist, 'title' => $title]);
    }

    /** @return Collection<int, self> gli album di «Da scegliere», nel loro ordine (S-LIS-06) */
    public static function toChoose(CarbonImmutable $now): Collection
    {
        return self::query()->with('reviews')
            ->whereNull('chosen_at')->where('is_dismissed', false)->where('leaves_on', '>', $now->toDateString())->get()
            ->filter(fn (self $album): bool => $album->isShown())
            ->sortBy([
                fn (self $one, self $other): int => $other->reviews->count() <=> $one->reviews->count(),
                fn (self $one, self $other): int => $other->entered_on <=> $one->entered_on,
                fn (self $one, self $other): int => ($other->bestScore() ?? -1) <=> ($one->bestScore() ?? -1),
                fn (self $one, self $other): int => [$one->artist_key, $one->title_key] <=> [$other->artist_key, $other->title_key],
            ]);
    }

    /** @return Collection<int, self> gli album di «Scelti», dall'ultimo scelto (S-LIS-13) */
    public static function chosen(): Collection
    {
        return self::query()->whereNotNull('chosen_at')->where('is_removed', false)->latest('chosen_at')->latest('id')->get();
    }

    /** @return Builder<self> gli album che possono andare a Lidarr: scelti da almeno un minuto e non tolti (S-LIS-20, S-DOW-01) */
    public static function readyForLidarr(CarbonImmutable $now): Builder
    {
        return self::query()->where('chosen_at', '<=', $now->utc()->subSeconds(self::UNDO_SECONDS))->where('is_removed', false);
    }

    /**
     * Ciò che conta di un nome per dire se due album sono lo stesso (S-LIS-03): lettere e cifre, senza
     * maiuscole e accenti; «Ⅲ» e «Ｖ» valgono «III» e «V». Le scritture non latine restano come sono, con i
     * loro segni, e anche una lettera senza una forma semplice o un nome di soli segni: nel dubbio due album
     * restano due, perché uniti per sbaglio non si separano più.
     */
    public static function key(string $name): string
    {
        if (preg_match('/[\p{L}\p{N}]/u', $name) !== 1) {
            return $name;
        }

        $letters = (string) preg_replace('/(?:^|[^\p{L}\p{M}\p{N}])\p{M}*/u', '', str_replace('&', 'and', $name));
        $letters = new UnicodeString($letters)->normalize(UnicodeString::NFKC)->toString();

        return Str::lower((string) preg_replace_callback('/\p{Latin}\p{M}*/u', fn (array $letter): string => Str::ascii($letter[0]) ?: $letter[0], $letters));
    }

    /** È lui, scritto in un altro modo o no (S-LIS-03, S-DOW-03). */
    public function isNamed(string $artist, string $title): bool
    {
        return self::key($artist) === $this->artist_key && self::key($title) === $this->title_key;
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->orderBy('id');
    }

    public function bestScore(): ?float
    {
        return $this->reviews->max(fn (Review $review): ?float => $review->score);
    }

    /** Aggiunge o aggiorna la recensione di un sito, e rivede se l'album si vede e fino a quando (da S-LIS-01 a S-LIS-09). */
    public function addReview(IncomingReview $incoming, CarbonImmutable $now): void
    {
        $wasShown = $this->isShown();
        $isNewSite = $this->reviews->doesntContain('source', $incoming->source);

        // Una rilettura che non trova più il voto non lo cancella: un album nascosto tornerebbe in lista (S-LIS-09).
        if ($isNewSite || $incoming->score !== null) {
            $this->reviews()->updateOrCreate(['source' => $incoming->source], ['url' => $incoming->url, 'score' => $incoming->score]);
            $this->load('reviews');
        }

        // Resta il primo genere; uno con «circa» lascia il posto al primo sicuro (S-LIS-03).
        if ($this->genre === null || ($this->is_genre_guessed && $incoming->genre !== null && ! $incoming->isGenreGuessed)) {
            $this->genre = $incoming->genre;
            $this->is_genre_guessed = $incoming->isGenreGuessed;
        }

        if ($this->isShown() && (! $wasShown || ($isNewSite && self::isGoodEnough($incoming->score)))) {
            $this->entered_on = $now->toDateString();
            $this->leaves_on = $now->addMonthNoOverflow()->toDateString();
        }

        $this->save();
    }

    /** Una scelta sola, anche con un doppio tocco o da una pagina vecchia (S-LIS-11); vale più di un «No» (S-LIS-21). */
    public function choose(CarbonImmutable $now): void
    {
        self::query()->whereKey($this->id)->whereNull('chosen_at')->update(['chosen_at' => $now->utc(), 'status' => AlbumStatus::Searching, 'note' => StatusNote::Undelivered, 'is_dismissed' => false]);
        $this->refresh();
    }

    /** Dopo il minuto non cambia niente: l'album è già partito (S-LIS-20). */
    public function undoChoice(CarbonImmutable $now): void
    {
        self::query()->whereKey($this->id)->where('chosen_at', '>', $now->utc()->subSeconds(self::UNDO_SECONDS))->update(['chosen_at' => null, 'status' => null, 'note' => null]);
        $this->refresh();
    }

    /** Quanti secondi restano per annullare la scelta; zero se è tardi o se l'album non è scelto. */
    public function secondsToUndo(CarbonImmutable $now): int
    {
        return $this->chosen_at === null ? 0 : max(0, self::UNDO_SECONDS - (int) $this->chosen_at->diffInSeconds($now));
    }

    /** «No»: non torna più, qualunque recensione arrivi. Un album intanto scelto resta scelto (S-LIS-21). */
    public function dismiss(): void
    {
        self::query()->whereKey($this->id)->whereNull('chosen_at')->update(['is_dismissed' => true]);
        $this->refresh();
    }

    /** Il «Rimetti» di «Da scegliere»: il mese resta quello di prima (S-LIS-21). */
    public function undoDismissal(): void
    {
        $this->is_dismissed = false;
        $this->save();
    }

    /** Com'è adesso, non quando è cominciato il giro: intanto può averlo annullato o tolto. */
    public function isStillChosen(): bool
    {
        $this->refresh();

        return $this->chosen_at !== null && ! $this->is_removed;
    }

    /** Lo swipe: solo per gli stati che si possono togliere, anche se la pagina ne mostrava un altro (S-LIS-15). */
    public function remove(): void
    {
        self::query()->whereKey($this->id)->whereIn('status', AlbumStatus::removable())->update(['is_removed' => true]);
        $this->refresh();
    }

    public function restore(): void
    {
        $this->is_removed = false;
        $this->save();
    }

    private function isShown(): bool
    {
        return $this->reviews->isNotEmpty() && self::isGoodEnough($this->bestScore());
    }

    /** Un voto buono, o nessun voto: se no l'album è nascosto (S-LIS-01, S-LIS-02). */
    private static function isGoodEnough(?float $score): bool
    {
        return $score === null || $score >= self::GOOD_SCORE;
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'is_genre_guessed' => 'boolean',
            'chosen_at' => 'immutable_datetime',
            'status' => AlbumStatus::class,
            'note' => StatusNote::class,
            'note_on' => 'immutable_date',
            'searches' => 'integer',
            'is_removed' => 'boolean',
            'is_dismissed' => 'boolean',
        ];
    }
}
