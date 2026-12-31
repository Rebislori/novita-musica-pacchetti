<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

/** Le tre playlist del programma, un gradino dopo l'altro (D-0017). */
enum PlaylistKind: string
{
    /** Due brani di ogni album arrivato. */
    case Samples = 'samples';

    /** Gli album di cui è piaciuto un brano. */
    case HeartedAlbums = 'hearted_albums';

    /** Tutti i dischi degli artisti di cui è piaciuto un album. */
    case ArtistsToJudge = 'artists_to_judge';

    /** Il nome con cui nasce in Plex: poi il proprietario può cambiarlo (S-PLA-15). */
    public function title(): string
    {
        return match ($this) {
            self::Samples => __('playlists.samples'),
            self::HeartedAlbums => __('playlists.hearted_albums'),
            self::ArtistsToJudge => __('playlists.artists_to_judge'),
        };
    }
}
