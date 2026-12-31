<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * Un brano di un album della libreria, e il numero con cui è in Plex adesso: se Plex rifà la libreria o Lidarr mette
 * un file migliore il numero cambia, il brano resta lui (S-PLA-09).
 *
 * @property-read LibraryAlbum $album
 */
final class LibraryTrack extends Model
{
    /** I più corti di solito sono introduzioni (S-PLA-03). */
    private const int SHORT_MILLISECONDS = 120_000;

    protected $attributes = ['plex_id' => null, 'sad_as' => null];

    /** @return BelongsTo<LibraryAlbum, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(LibraryAlbum::class, 'library_album_id');
    }

    public function describe(string $path, PlexTrack $track): self
    {
        $this->path = $path;
        $this->title = $track->title;
        $this->disc = $track->disc;
        $this->number = $track->number;
        $this->milliseconds = $track->milliseconds;
        $this->plex_id = $track->id;
        $this->plex_album_id = $track->albumId;
        $this->plex_artist_id = $track->artistId;

        return $this;
    }

    /** @param array<int, PlexTrack> $inPlex i brani di quell'album in Plex. Il suo numero c'è, ed è ancora di questa musica? (S-PLA-16) */
    public function isAmong(array $inPlex): bool
    {
        return ($inPlex[$this->plex_id] ?? null)?->isBeside($this->path) === true;
    }

    public function isShort(): bool
    {
        return $this->milliseconds < self::SHORT_MILLISECONDS;
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'disc' => 'integer', 'number' => 'integer', 'milliseconds' => 'integer', 'plex_id' => 'integer',
            'plex_album_id' => 'integer', 'plex_artist_id' => 'integer', 'sad_as' => 'integer',
        ];
    }
}
