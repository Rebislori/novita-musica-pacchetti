<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Illuminate\Database\Eloquent\Collection;

/** Le facce tristi che ci sono adesso in Plex, e quali contano: è l'inizio di una cancellazione, nel dubbio no (S-PLA-24). */
final readonly class SadFaces
{
    /** @param array<int, int> $tracks i brani, e quando l'hanno avuta: 0 se non si sa */
    private function __construct(private array $tracks) {}

    public static function in(Plex $plex): self
    {
        return new self($plex->sadTracks());
    }

    /** @return list<int> */
    public function tracks(): array
    {
        return array_keys($this->tracks);
    }

    /**
     * I brani di un disco con una faccina che conta: messa dopo che il disco è entrato in una playlist del programma, e
     * dopo l'ultimo gesto che ha già avuto effetto (S-PLA-27).
     *
     * @return Collection<int, LibraryTrack>
     */
    public function on(LibraryAlbum $album): Collection
    {
        $enteredAt = $album->placements->min(fn (Placement $placement): int => $placement->created_at?->getTimestamp() ?? PHP_INT_MAX) ?? PHP_INT_MAX;
        $spentAt = $album->gestures_spent_at?->getTimestamp() ?? 0;

        return $album->tracksInPlex()->filter(fn (LibraryTrack $track): bool => ($this->tracks[$track->plex_id] ?? 0) > max($enteredAt, $spentAt));
    }

    /** Quando ha avuto l'ultima, in secondi dal 1970; zero se non ne ha una che conta. */
    public function lastOn(LibraryAlbum $album): int
    {
        return $this->on($album)->max(fn (LibraryTrack $track): int => $this->tracks[$track->plex_id] ?? 0) ?? 0;
    }
}
