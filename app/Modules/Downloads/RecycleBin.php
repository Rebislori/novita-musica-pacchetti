<?php

declare(strict_types=1);

namespace App\Modules\Downloads;

use Illuminate\Support\Facades\Lang;

/** Il cestino di Lidarr: un disco cancellato per sbaglio si riprende da lì, quindi senza non si cancella niente (S-PLA-30). */
final readonly class RecycleBin
{
    private const int LEAST_DAYS = 30;

    /** Zero, per Lidarr, vuol dire che non lo svuota mai. */
    private const int NEVER_EMPTIED = 0;

    /**
     * @param  string  $folder  vuota se è spento
     * @param  int  $days  dopo quanti giorni lo svuota
     * @param  list<string>  $musicFolders
     */
    public function __construct(private string $folder, private int $days, private array $musicFolders) {}

    /** @return string|null cosa non va, da scrivere in un avviso; niente se è a posto */
    public function problem(): ?string
    {
        if (trim($this->folder) === '') {
            return __('notices.bin_off');
        }

        if (array_any($this->musicFolders, $this->isInside(...))) {
            return __('notices.bin_inside_music');
        }

        $isEmptiedEarly = $this->days !== self::NEVER_EMPTIED && $this->days < self::LEAST_DAYS;

        return $isEmptiedEarly ? Lang::choice('notices.bin_emptied_early', $this->days) : null;
    }

    /** Lì Plex vedrebbe ancora i dischi cancellati. */
    private function isInside(string $musicFolder): bool
    {
        return str_starts_with(rtrim($this->folder, '/').'/', rtrim($musicFolder, '/').'/');
    }
}
