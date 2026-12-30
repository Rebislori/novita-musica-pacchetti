<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use App\Modules\Inbox\Inbox;
use App\Support\Installation;
use App\Support\LocalClock;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\LockTimeoutException;
use Illuminate\Filesystem\LockableFile;

/**
 * Legge i siti per cui è ora; se non è ora non fa niente. La lancia ogni minuto
 * server/systemd/novita-musica-siti.service, separata dagli altri lavori: la
 * prima lettura dura più di dieci minuti.
 */
final class ReadSourcesCommand extends Command
{
    protected $signature = 'sources:read';

    protected $description = 'Legge i siti di recensioni, se è ora';

    public function handle(): int
    {
        // Dove ci sono dati finti non si legge mai un sito vero (S-SIT-16).
        if (Installation::hasFakeData()) {
            return self::SUCCESS;
        }

        // Il blocco si scioglie da solo se il programma si spegne a metà (S-SIT-10).
        $lock = new LockableFile(storage_path('framework/sources.lock'), 'c+');

        try {
            $lock->getExclusiveLock();
        } catch (LockTimeoutException) {
            return self::SUCCESS;
        }

        $reader = new Reader(new Inbox);

        foreach ($this->sources() as $source) {
            $reading = DailyReading::of($source->name());

            if ($reading->isDue(LocalClock::now())) {
                // Se non si riesce a salvare com'è andata, gli altri siti si leggono lo stesso (S-SIT-12).
                rescue(fn () => $reader->read($source, $reading));
            }
        }

        $lock->close();

        return self::SUCCESS;
    }

    /** @return list<Source> dal più svelto. Extreminal per ultimo: scrive gli artisti in maiuscolo, e nella lista resta il primo nome che arriva */
    private function sources(): array
    {
        return [new MetalUnderground, new AngryMetalGuy, new LastRites, new Extreminal];
    }
}
