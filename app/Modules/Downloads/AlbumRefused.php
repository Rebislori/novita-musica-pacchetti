<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use RuntimeException;

/** Lidarr risponde ma non vuole un album (S-DOW-16). Il messaggio va nel log: solo il codice e, se c'è, il motivo che Lidarr scrive per le persone. */
final class AlbumRefused extends RuntimeException {}
