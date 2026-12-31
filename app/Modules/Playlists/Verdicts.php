<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use App\Modules\Downloads\DiscographyAlbum;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Cosa entra in «Da cancellare», e cosa se ne salva: tra un cuore e una faccina triste vince l'ultimo gesto (S-PLA-25). */
final readonly class Verdicts
{
    /** Di più, in un giro solo, può essere Symfonium reinstallato che rimanda le stelle vecchie (S-PLA-32). */
    private const int MOST_AT_ONCE = 20;

    private const int DAYS_TOLD = 7;

    /** Quanti dischi avevano una faccina che non conta più, perché erano troppi o perché il programma era fermo. */
    public const string TOO_MANY = 'playlists.too_many_faces';

    public const string MISSED = 'playlists.missed_faces';

    /** I dischi salvati quando Lidarr ne aveva già cancellato una parte. */
    public const string HALF_DELETED = 'playlists.half_deleted';

    public function __construct(private Plex $plex, public Hearts $hearts, private SadFaces $faces) {}

    public function apply(CarbonImmutable $now): void
    {
        DB::transaction(function () use ($now): void {
            foreach (Deletion::open()->get() as $deletion) {
                $this->review($deletion, $now);
            }

            $this->condemnNew($now);
        });
    }

    /**
     * I dischi che una faccina nuova sta per portare in «Da cancellare»: solo quelli passati da «Novità», o scaricati per
     * completare un artista (S-PLA-24).
     *
     * @return Collection<int, LibraryAlbum>
     */
    public function albumsToCondemn(): Collection
    {
        return LibraryAlbum::query()->doesntHave('deletion')
            ->whereHas('tracks', fn (Builder $track) => $track->whereIntegerInRaw('plex_id', $this->faces->tracks()))
            ->where(fn (Builder $album) => $album
                ->whereIn('id', LibraryAlbum::everIn(PlaylistKind::Samples)->select('id'))
                ->orWhere(fn (Builder $album) => $album->whereNotNull('downloaded_at')->whereIn('catalog_code', DiscographyAlbum::query()->select('catalog_code'))))
            ->with('tracks', 'placements')->orderBy('id')->get()
            ->filter(fn (LibraryAlbum $album): bool => $this->faces->lastOn($album) > $this->hearts->lastOn($album) && $this->isFaceItsOwn($album));
    }

    /** Un cuore più nuovo, un brano tolto dalla playlist o una faccina tolta: il proprietario lo vuole tenere. */
    public function isSaved(Deletion $deletion): bool
    {
        return $deletion->isTakenOut() || $this->hasNewerHeart($deletion) || $this->hasLostFace($deletion);
    }

    /** Un cuore più nuovo lo salva, e resta valido: da qui può portare avanti il disco come ogni altro (S-PLA-25). */
    public function saveByHeart(Deletion $deletion, CarbonImmutable $now): void
    {
        $this->save($deletion, $deletion->face_at, $now);
        Playlist::of(PlaylistKind::HeartedAlbums)->takeAgain($deletion->album);
    }

    /**
     * Un album in attesa si segna subito, perché quando Plex ne trova i file nuovi la faccina non si vede più; nella playlist
     * entra allora. Ma il suo vecchio numero può essere già di un'altra musica: lo dice la cartella (S-PLA-16).
     */
    private function isFaceItsOwn(LibraryAlbum $album): bool
    {
        if ($album->waiting_since === null) {
            return true;
        }

        $inPlex = $this->plex->tracksAround($album);

        return $this->faces->on($album)->contains(fn (LibraryTrack $track): bool => $track->isAmong($inPlex));
    }

    private function review(Deletion $deletion, CarbonImmutable $now): void
    {
        $album = $deletion->album;

        if ($album->waiting_since === null) {
            // Una faccina in più: se poi la toglie, il disco è salvo lo stesso.
            $deletion->face_at = $deletion->face_at->max(CarbonImmutable::createFromTimestampUTC($this->faces->lastOn($album)));
            $deletion->save();
        }

        if ($this->hasNewerHeart($deletion)) {
            $this->saveByHeart($deletion, $now);
        } elseif ($this->isSaved($deletion)) {
            $this->save($deletion, $now, $now);
        } else {
            $this->remember($album);
        }
    }

    /** Anche se Plex ne sta cercando i file nuovi: quando li trova dà altri numeri, e il cuore non si vede più. */
    private function hasNewerHeart(Deletion $deletion): bool
    {
        return $this->hearts->lastOn($deletion->album) >= $deletion->face_at->getTimestamp();
    }

    /** Con lo stesso numero di quando si è vista. Se quel numero in Plex non c'è più è cambiato il file, e non si sa (S-PLA-31). */
    private function hasLostFace(Deletion $deletion): bool
    {
        $sad = $this->faces->on($deletion->album)->modelKeys();
        $without = $deletion->album->tracksInPlex()->filter(fn (LibraryTrack $track): bool => $track->sad_as === $track->plex_id && ! in_array($track->id, $sad, true));

        if ($without->isEmpty()) {
            return false;
        }

        $inPlex = $this->plex->tracksAround($deletion->album);

        // Non si guarda la cartella: Lidarr può averle cambiato nome, e nel dubbio il disco si tiene.
        return $without->contains(fn (LibraryTrack $track): bool => isset($inPlex[$track->plex_id]));
    }

    /** @param CarbonImmutable $spentAt i gesti fino a qui non lo riportano più da nessuna parte (S-PLA-27) */
    private function save(Deletion $deletion, CarbonImmutable $spentAt, CarbonImmutable $now): void
    {
        $album = $deletion->album;
        $album->gestures_spent_at = $spentAt->utc();

        // Se la cancellazione era a metà, si riguarda quali file restano.
        $album->waiting_since ??= $deletion->started_at === null ? null : $now->utc();

        if ($deletion->has_begun) {
            $halfDeleted = Cache::get(self::HALF_DELETED);
            Cache::put(self::HALF_DELETED, [...(is_array($halfDeleted) ? $halfDeleted : []), __('notices.half_deleted', ['title' => $album->title, 'artist' => $album->artist])], $now->addDays(self::DAYS_TOLD));
        }

        $album->save();
        $album->tracks()->update(['sad_as' => null]);
        PlacedTrack::query()->where('placement_id', $deletion->placement()?->id)->update(['is_wanted' => false]);
        $deletion->delete();
    }

    private function condemnNew(CarbonImmutable $now): void
    {
        $playlist = Playlist::of(PlaylistKind::AlbumsToDelete);
        $restartedAt = $playlist->restarted_at?->getTimestamp() ?? 0;
        [$new, $missed] = $this->albumsToCondemn()->partition(fn (LibraryAlbum $album): bool => $this->faces->lastOn($album) > $restartedAt);
        $this->ignore($missed, self::MISSED, $now);

        if ($new->count() > self::MOST_AT_ONCE) {
            $this->ignore($new, self::TOO_MANY, $now);

            return;
        }

        foreach ($new as $album) {
            Deletion::query()->create(['library_album_id' => $album->id, 'face_at' => CarbonImmutable::createFromTimestampUTC($this->faces->lastOn($album))]);
            $playlist->takeAgain($album);
            $this->remember($album);
        }
    }

    /**
     * Queste faccine non contano più: per una settimana un avviso dice di rimetterle (S-PLA-31, S-PLA-32).
     *
     * @param  Collection<int, LibraryAlbum>  $albums
     */
    private function ignore(Collection $albums, string $notice, CarbonImmutable $now): void
    {
        if ($albums->isNotEmpty()) {
            LibraryAlbum::query()->whereKey($albums->modelKeys())->update(['gestures_spent_at' => $now->utc()]);
            Cache::put($notice, $albums->count(), $now->addDays(self::DAYS_TOLD));
        }
    }

    private function remember(LibraryAlbum $album): void
    {
        foreach ($this->faces->on($album) as $track) {
            $track->sad_as = $track->plex_id;
            $track->save();
        }
    }
}
