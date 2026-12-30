<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use App\Support\Installation;
use App\Support\MaskedLogFormatter;
use Illuminate\Support\Facades\File;

/**
 * Dove sta Lidarr, la sua chiave e il contatto che chiede MusicBrainz. Stanno in un file del container che legge
 * solo il programma, fuori dal database: tornando alla versione di prima il collegamento resta (docs/ambiente.md).
 */
final readonly class Connection
{
    private const int ONLY_THE_PROGRAM = 0600;

    /** Chi ne ha uno in mano può fare errori che lo contengono: da qui il log lo copre (S-DOW-18). */
    public function __construct(public string $address, public string $key, public string $contact)
    {
        MaskedLogFormatter::hide((string) parse_url($address, PHP_URL_HOST), $key);
    }

    /** Niente se non è mai stato collegato. Dove ci sono dati finti non vale nemmeno uno copiato dalla definitiva (S-DOW-20). */
    public static function saved(): ?self
    {
        if (Installation::hasFakeData() || ! File::exists(self::path())) {
            return null;
        }

        /** @var array{address: string, key: string, contact: string} $saved */
        $saved = File::json(self::path(), JSON_THROW_ON_ERROR);

        return new self($saved['address'], $saved['key'], $saved['contact']);
    }

    public function save(): void
    {
        $values = ['address' => $this->address, 'key' => $this->key, 'contact' => $this->contact];
        // In un colpo solo: se si spegne a metà resta il collegamento di prima.
        File::replace(self::path(), json_encode($values, JSON_THROW_ON_ERROR), self::ONLY_THE_PROGRAM);
    }

    private static function path(): string
    {
        return storage_path('app/lidarr.json');
    }
}
