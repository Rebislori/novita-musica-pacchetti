<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use RuntimeException;

/** Lidarr dà errore cercando un album nel suo catalogo: può essere giù per tutti, o solo per quell'album. Lo dice Lidarr::isCatalogUp(). */
final class EntryUnavailable extends RuntimeException {}
