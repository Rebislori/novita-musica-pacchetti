<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use InvalidArgumentException;

/** Una recensione che la lista rifiuta: chi l'ha consegnata deve saperlo (S-LIS-19). */
final class InvalidReview extends InvalidArgumentException {}
