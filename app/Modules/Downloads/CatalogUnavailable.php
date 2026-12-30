<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use RuntimeException;

/** MusicBrainz, o il catalogo di Lidarr, non risponde o dice di aspettare: si fermano tutte le consegne (S-DOW-24). */
final class CatalogUnavailable extends RuntimeException {}
