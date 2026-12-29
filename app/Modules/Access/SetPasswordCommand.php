<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Illuminate\Console\Command;

/**
 * Mette o cambia la password dalla console del container, senza mostrarla
 * (D-0006). La lancia «novita-musica password» (server/novita-musica.sh).
 */
final class SetPasswordCommand extends Command
{
    private const int MIN_LENGTH = 8;

    protected $signature = 'access:password';

    protected $description = 'Mette o cambia la password della lista';

    public function handle(): int
    {
        $password = $this->secret(__('access.ask'));

        if (! is_string($password) || mb_strlen($password) < self::MIN_LENGTH) {
            $this->error(__('access.short', ['min' => self::MIN_LENGTH]));

            return self::FAILURE;
        }

        if ($this->secret(__('access.repeat')) !== $password) {
            $this->error(__('access.different'));

            return self::FAILURE;
        }

        Owner::setPassword($password);
        $this->info(__('access.saved'));

        return self::SUCCESS;
    }
}
