<?php

declare(strict_types=1);

namespace App\Modules\Playlists;

/** Le playlist del programma: tre gradini uno dopo l'altro (D-0017), e quella da cui si cancella (D-0018). */
enum PlaylistKind: string
{
    /** Due brani di ogni album arrivato. */
    case Samples = 'samples';

    /** Gli album di cui è piaciuto un brano. */
    case HeartedAlbums = 'hearted_albums';

    /** Tutti i dischi degli artisti di cui è piaciuto un album. */
    case ArtistsToJudge = 'artists_to_judge';

    /** I dischi con una faccina triste (S-PLA-24). */
    case AlbumsToDelete = 'albums_to_delete';

    /** Il nome con cui nasce in Plex: poi il proprietario può cambiarlo (S-PLA-15). */
    public function title(): string
    {
        return match ($this) {
            self::Samples => __('playlists.samples'),
            self::HeartedAlbums => __('playlists.hearted_albums'),
            self::ArtistsToJudge => __('playlists.artists_to_judge'),
            self::AlbumsToDelete => __('playlists.albums_to_delete'),
        };
    }
}
