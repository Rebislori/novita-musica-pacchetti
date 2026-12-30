<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use RuntimeException;
use Throwable;

/** Un tentativo andato male (S-SIT-13). Il messaggio va nel log: dice il perché, mai il testo della pagina (S-SIT-11). */
final class SourceUnreadable extends RuntimeException
{
    /** @param bool $isPageMissing la pagina non c'è, o non c'è più: riprovare non serve */
    public function __construct(string $reason, public readonly bool $isPageMissing = false, ?Throwable $previous = null)
    {
        parent::__construct($reason, previous: $previous);
    }
}
