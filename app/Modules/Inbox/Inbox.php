<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * L'ingresso della lista per gli altri moduli (regola 4.3): Siti consegna le
 * recensioni, Download gli stati, tutti e due com'è andata ogni lettura.
 */
final class Inbox
{
    /** Quante ricerche si fanno in tutto (S-DOW-10): Download le conta, «Scelti» lo scrive. */
    public const int SEARCHES = 7;

    /** Un album nuovo, un sito in più su uno che c'è già, o un voto corretto: decide Album::addReview(). */
    public function receive(IncomingReview $review, CarbonImmutable $now): Album
    {
        return DB::transaction(function () use ($review, $now): Album {
            $album = Album::of($review->artist, $review->title);
            $album->addReview($review, $now);

            return $album;
        });
    }

    /**
     * Lo stato di un album scelto (S-LIS-13), e cosa si legge sotto (S-DOW-28).
     *
     * @param  CarbonImmutable|null  $noteOn  la data dentro la frase
     * @param  int  $searches  le ricerche finite, per la frase che le conta
     */
    public function recordStatus(Album $album, AlbumStatus $status, ?StatusNote $note = null, ?CarbonImmutable $noteOn = null, int $searches = 0): void
    {
        if ($album->chosen_at === null) {
            throw new LogicException('Solo un album scelto ha uno stato.');
        }

        $album->status = $status;
        $album->note = $note;
        $album->note_on = $noteOn;
        $album->searches = $searches;
        $album->save();
    }

    /**
     * Un disco cancellato dalla libreria: sparisce da «Scelti» qualunque stato abbia, e in «Da scegliere» non torna, nemmeno
     * se un sito lo recensisce solo dopo (S-PLA-29).
     *
     * @param  list<int>  $chosen  gli album della lista che erano quel disco
     */
    public function discard(string $artist, string $title, array $chosen): void
    {
        $named = Album::of($artist, $title);
        $named->dismiss();
        Album::query()->whereKey([$named->id, ...$chosen])->whereNotNull('chosen_at')->update(['is_removed' => true]);
    }

    /**
     * @param  string  $origin  il nome del sito, Reading::LIDARR o Reading::MUSICBRAINZ
     * @param  bool  $isKeyRefused  Lidarr risponde, ma rifiuta la chiave (S-DOW-26)
     * @param  bool  $areAlbumsGone  Lidarr risponde, ma non ha più nessuno degli album da seguire (S-DOW-13)
     */
    public function recordReading(string $origin, bool $succeeded, CarbonImmutable $now, bool $isKeyRefused = false, bool $areAlbumsGone = false): void
    {
        Reading::of($origin)->record($succeeded, $now, $isKeyRefused, $areAlbumsGone);
    }
}
