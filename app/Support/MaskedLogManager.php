<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Log\LogManager;
use Monolog\Formatter\FormatterInterface;
use Override;

/**
 * Il log di Laravel, con la maschera al posto del formato di partenza. Così
 * la hanno tutti i canali: i nostri, quelli che Laravel aggiunge da solo,
 * quello di emergenza e quelli creati al volo (regola 9.1).
 */
final class MaskedLogManager extends LogManager
{
    #[Override]
    protected function formatter(): FormatterInterface
    {
        return new MaskedLogFormatter;
    }
}
