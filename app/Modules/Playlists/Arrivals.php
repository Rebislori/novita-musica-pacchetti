<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Downloads\Discography;
use App\Modules\Downloads\Lidarr;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Gli album che Lidarr ha finito di scaricare, e in quale playlist vanno (S-PLA-01). */
final readonly class Arrivals
{
    /** Più del mese più lungo: ciò che è arrivato prima in «Novità» non ci starebbe più. */
    private const int DAYS = 32;

    public function __construct(private Lidarr $lidarr) {}

    public function read(CarbonImmutable $now): void
    {
        $since = $now->subDays(self::DAYS);
        $known = LibraryAlbum::query()->where('downloaded_at', '>=', $since->utc())->get()->keyBy('lidarr_id');

        foreach ($this->lidarr->downloadedSince($since) as $id => $downloadedAt) {
            if ($known->get($id)?->downloaded_at?->gte($downloadedAt) !== true) {
                $this->take($id, $downloadedAt, $now);
            }
        }
    }

    /** Se non è ancora intero non si segna niente: si riguarda al giro dopo. */
    private function take(int $id, CarbonImmutable $downloadedAt, CarbonImmutable $now): void
    {
        $seen = $this->lidarr->album($id);

        if ($seen === null || ! $seen->isWhole) {
            return;
        }

        $album = LibraryAlbum::of($seen);
        $isFirstTime = $album->downloaded_at === null;
        // Si conta una volta sola: con un'edizione che ha più brani il conto darebbe il giorno di quella (S-PLA-09).
        $arrivedAt = $isFirstTime ? $this->lidarr->arrivalOf($seen) : null;

        if ($arrivedAt !== null) {
            $album->arrive($arrivedAt, $now);
        }

        $album->downloaded_at = $downloadedAt->utc();
        DB::transaction(fn () => $this->place($album, $isFirstTime, $now));
    }

    private function place(LibraryAlbum $album, bool $isFirstTime, CarbonImmutable $now): void
    {
        $album->save();

        if ($album->isNew($now) && ! Discography::isOnlyHere($album->catalog_code)) {
            Playlist::of(PlaylistKind::Samples)->admit($album);
        }

        // Con dei file migliori non ci entra uno che ne era rimasto fuori, perché stava in «Da cancellare» (S-PLA-27).
        if ($isFirstTime && JudgedArtist::isToJudge($album->artist_code)) {
            Playlist::of(PlaylistKind::ArtistsToJudge)->admit($album);
        }

        // Di un album che non sta in nessuna playlist non interessa se Plex lo vede.
        $album->waiting_since = $album->placements()->exists() ? $album->downloaded_at : null;
        $album->save();
    }
}
