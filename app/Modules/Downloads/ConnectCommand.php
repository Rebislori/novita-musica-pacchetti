<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Support\Installation;
use Closure;
use Illuminate\Console\Command;

/**
 * Collega Lidarr, o cambia il collegamento, dalla console del container: la chiave non si vede (S-DOW-17). La
 * lancia «novita-musica lidarr» (server/novita-musica.sh).
 */
final class ConnectCommand extends Command
{
    protected $signature = 'downloads:connect';

    protected $description = 'Collega Lidarr, o cambia indirizzo, chiave e contatto';

    public function handle(): int
    {
        if (Installation::hasFakeData()) {
            return $this->refuse(__('downloads.fake_data'));
        }

        // Un file rovinato non impedisce di rifarlo: l'errore resta nel log.
        $saved = rescue(Connection::saved(...));

        if ($saved !== null) {
            $this->info(__('downloads.already_connected'));
        }

        $connection = $this->askConnection($saved);

        return $connection === null ? self::FAILURE : $this->tryAndSave($connection);
    }

    /** Una cosa alla volta: al primo valore che non va ci si ferma, e lo si è già detto. */
    private function askConnection(?Connection $saved): ?Connection
    {
        $address = $this->value($this->ask(__('downloads.ask_address')), $saved?->address, self::address(...), __('downloads.bad_address'));

        if ($address === null) {
            return null;
        }

        $key = $this->value($this->secret(__('downloads.ask_key')), $saved?->key, self::key(...), __('downloads.bad_key'));

        if ($key === null) {
            return null;
        }

        $contact = $this->value($this->ask(__('downloads.ask_contact')), $saved?->contact, self::contact(...), __('downloads.bad_contact'));

        return $contact === null ? null : new Connection($address, $key, $contact);
    }

    private function tryAndSave(Connection $connection): int
    {
        try {
            new Lidarr($connection)->check();
        } catch (LidarrUnavailable $stop) {
            return $this->refuse(match ($stop->problem) {
                LidarrProblem::NoAnswer => __('downloads.no_answer'),
                LidarrProblem::KeyRefused => __('downloads.key_refused'),
                LidarrProblem::NotLidarr => __('downloads.not_lidarr'),
            });
        }

        $connection->save();
        $this->info(__('downloads.connected'));

        return self::SUCCESS;
    }

    /**
     * Ciò che si è scritto, o ciò che c'era se è vuoto.
     *
     * @param  Closure(string): ?string  $read  il valore scritto come si salva, o niente se non va
     */
    private function value(mixed $typed, ?string $before, Closure $read, string $problem): ?string
    {
        $typed = is_string($typed) ? trim($typed) : '';
        $value = $typed === '' ? $before : $read($typed);

        if ($value === null) {
            $this->refuse($typed === '' ? __('downloads.all_needed') : $problem);
        }

        return $value;
    }

    /** Nel browser «http://» di solito non si vede, e una barra in fondo c'è. */
    private static function address(string $typed): ?string
    {
        $address = rtrim(str_contains($typed, '://') ? $typed : "http://{$typed}", '/');

        return self::isWebAddress($address) ? $address : null;
    }

    /** Solo segni che si vedono: con un tasto freccia dentro, l'errore di chi spedisce la richiesta mostrerebbe la chiave. */
    private static function key(string $typed): ?string
    {
        return preg_match('/^[\x21-\x7E]+$/', $typed) === 1 ? $typed : null;
    }

    private static function contact(string $typed): ?string
    {
        return self::isWebAddress($typed) || filter_var($typed, FILTER_VALIDATE_EMAIL) !== false ? $typed : null;
    }

    private static function isWebAddress(string $text): bool
    {
        return preg_match('#^https?://#i', $text) === 1 && filter_var($text, FILTER_VALIDATE_URL) !== false;
    }

    private function refuse(string $reason): int
    {
        $this->error($reason.' '.__('downloads.unchanged'));

        return self::FAILURE;
    }
}
