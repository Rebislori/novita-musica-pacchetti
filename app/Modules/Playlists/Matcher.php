<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Downloads\Lidarr;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Quando Plex ha tutti i file di un album, mette i suoi brani nelle playlist in cui deve stare (S-PLA-02, S-PLA-09). */
final readonly class Matcher
{
    public function __construct(private Lidarr $lidarr, private Finder $finder, private Hearts $hearts) {}

    /** @return bool falso se di tutti gli album delle playlist, insieme, non si trova più niente: è la musica che manca, non sono loro */
    public function match(CarbonImmutable $now): bool
    {
        $waiting = LibraryAlbum::kept()->whereNotNull('waiting_since')->with('tracks', 'placements.playlist', 'placements.placedTracks')->get();

        if ($waiting->isEmpty()) {
            return true;
        }

        $inLidarr = [];
        $files = [];

        foreach ($waiting as $album) {
            $inLidarr[$album->id] = $this->lidarr->filesOf($album->lidarr_id, $album->catalog_code);
            // Ciò che Lidarr non ha più si cerca con i file di prima: in Plex può esserci ancora.
            $files[$album->id] = $inLidarr[$album->id] ?: array_values($album->tracks->map(fn (LibraryTrack $track): string => $track->path)->all());
        }

        // Un giorno in più: Plex può vedere un file prima che Lidarr dica di aver finito.
        $since = $waiting->reduce(fn (CarbonImmutable $since, LibraryAlbum $album): CarbonImmutable => $since->min($album->waiting_since), $now)->subDay();
        $found = $this->finder->find($waiting, $since, $files);
        $isLibraryThere = ! $this->isAllGone($waiting->filter(fn (LibraryAlbum $album): bool => $found[$album->id] === []));

        foreach ($waiting as $album) {
            if ($inLidarr[$album->id] === [] && $found[$album->id] === []) {
                // Non c'è più da nessuna parte: esce, e se torna ricomincia da capo. Ma non prima dei brani che il programma sta
                // togliendo da una playlist: a dimenticarli adesso resterebbero lì per sempre.
                if ($isLibraryThere && ! $this->isLeaving($album)) {
                    $album->delete();
                }
            } elseif ($this->isEnough($album, $found[$album->id], count($files[$album->id]), $now)) {
                DB::transaction(fn () => $this->settle($album, $found[$album->id]));
            }
        }

        return $isLibraryThere;
    }

    private function isLeaving(LibraryAlbum $album): bool
    {
        return $album->placements->flatMap(fn (Placement $placement): Collection => $placement->placedTracks)
            ->contains(fn (PlacedTrack $placed): bool => ! $placed->is_wanted && $placed->placed_as !== null);
    }

    /** @param Collection<int, LibraryAlbum> $unseen */
    private function isAllGone(Collection $unseen): bool
    {
        $placed = LibraryAlbum::query()->whereRelation('placements.placedTracks', 'is_wanted', true)->pluck('id');

        return $placed->count() > 1 && $placed->diff($unseen->modelKeys())->isEmpty();
    }

    /**
     * Servono tutti i file. Di un disco che in libreria c'era già basta ciò che Plex ha, la prima volta, e poi ciò che
     * aveva: chissà da quanto è così. Lo stesso dopo un mese di attesa.
     *
     * @param  array<string, PlexTrack>  $found
     */
    private function isEnough(LibraryAlbum $album, array $found, int $wanted, CarbonImmutable $now): bool
    {
        $isFirstTime = $album->tracks->isEmpty();
        $had = $album->tracksInPlex();
        $isAsBefore = $had->isNotEmpty() && $had->every(fn (LibraryTrack $track): bool => isset($found[$track->path]));
        $isOld = $album->downloaded_at === null && ($isFirstTime || $isAsBefore);
        $isTimeUp = ($isFirstTime || $found !== []) && $album->waiting_since?->addMonthNoOverflow()->lte($now) === true;

        return count($found) === $wanted || $isOld || $isTimeUp;
    }

    /** @param array<string, PlexTrack> $found */
    private function settle(LibraryAlbum $album, array $found): void
    {
        $known = TrackPairs::between($album->tracks, $found);
        $album->tracks()->whereKeyNot(array_column($known, 'id'))->update(['plex_id' => null]);

        foreach ($found as $path => $track) {
            $album->tracks()->save(($known[$path] ?? new LibraryTrack)->describe($path, $track));
        }

        $album->waiting_since = null;
        $album->save();
        Deletion::restart($album);
        $this->place($album->load('tracks'));
    }

    private function place(LibraryAlbum $album): void
    {
        foreach ($album->placements as $placement) {
            match ($placement->playlist->kind) {
                PlaylistKind::Samples => $this->sample($album, $placement),
                PlaylistKind::HeartedAlbums, PlaylistKind::AlbumsToDelete => $placement->addAlbum($album),
                // Mentre Plex lo cercava, sull'artista il proprietario può aver già deciso (S-PLA-21, S-PLA-22).
                PlaylistKind::ArtistsToJudge => JudgedArtist::isToJudge($album->artist_code) ? $placement->addAlbum($album) : null,
            };
        }
    }

    /** I brani si scelgono una volta sola (S-PLA-03). */
    private function sample(LibraryAlbum $album, Placement $placement): void
    {
        if ($placement->placedTracks->isEmpty()) {
            $placement->add(Samples::choose($album, $album->tracksInPlex()->whereNotIn('plex_id', $this->hearts->tracks())));
        }
    }
}
