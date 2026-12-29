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
    /** Un album nuovo, un sito in più su uno che c'è già, o un voto corretto: decide Album::addReview(). */
    public function receive(IncomingReview $review, CarbonImmutable $now): Album
    {
        return DB::transaction(function () use ($review, $now): Album {
            $album = Album::query()->firstOrCreate(
                ['artist_key' => Album::key($review->artist), 'title_key' => Album::key($review->title)],
                ['artist' => $review->artist, 'title' => $review->title, 'genre' => $review->genre],
            );
            $album->addReview($review, $now);

            return $album;
        });
    }

    /**
     * Lo stato che Lidarr dà a un album scelto (S-LIS-13). $recheckOn vale per «In attesa», $isStalled per un
     * download finito che Lidarr non importa.
     */
    public function recordStatus(Album $album, AlbumStatus $status, ?CarbonImmutable $recheckOn = null, bool $isStalled = false): void
    {
        if ($album->chosen_at === null) {
            throw new LogicException('Solo un album scelto ha uno stato.');
        }

        $album->status = $status;
        $album->recheck_on = $recheckOn;
        $album->is_stalled = $isStalled;
        $album->save();
    }

    /** @param string $origin il nome del sito, o Reading::LIDARR */
    public function recordReading(string $origin, bool $succeeded, CarbonImmutable $now): void
    {
        Reading::query()->firstOrNew(['origin' => $origin])->record($succeeded, $now);
    }
}
