<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Access\Owner;
use App\Modules\Inbox\Album;
use App\Modules\Inbox\AlbumStatus;
use App\Modules\Inbox\Inbox;
use App\Modules\Inbox\IncomingReview;
use App\Modules\Inbox\Reading;
use App\Support\Installation;
use App\Support\LocalClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use LogicException;

/**
 * I dati finti, sempre gli stessi: con «make dati-finti» il database torna a
 * questo stato. Nella definitiva si rifiuta (regola 7.5). Ogni modulo
 * aggiunge qui i suoi; l'utente è uno solo e ha la password finta.
 */
final class DatabaseSeeder extends Seeder
{
    /** Si entra con questa in sviluppo e in prova. Non è un segreto: lì i dati sono finti. */
    private const string FAKE_PASSWORD = 'dati-finti';

    /** Gli album di mockup/lista.html, che le prove di collaudo chiamano per nome: titolo, artista, genere, giorni fa, voti. */
    private const array TO_CHOOSE = [
        ['Rumore inventato', 'I Segnaposto', 'Black metal', 0, ['Last Rites' => null]],
        ['Titolo d\'esempio', 'Anna Prova', 'Death metal', 1, ['Angry Metal Guy' => 4.0, 'Extreminal' => null]],
        ['Primo disco finto', 'Nebbia di Prova', 'Doom metal', 3, ['Extreminal' => 4.25, 'Angry Metal Guy' => 2.5, 'Last Rites' => null]],
        ['Un titolo inventato molto lungo, con Unwahrscheinlichkeitsmusik', 'Próba Dźwięku i Łoś Zmyślony', 'Progressive metal', 2, ['Angry Metal Guy' => 3.5]],
        ['Senza catalogo', 'Coro Inventato', null, 4, ['MetalSucks' => null]],
    ];

    /** Dal primo scelto all'ultimo, un giorno per uno: titolo, artista, stato, e se il download è fermo. */
    private const array CHOSEN = [
        ['Introvabile', 'Ferro Immaginario', AlbumStatus::NotFound, false],
        ['Notte di prova', 'Dora Campione', AlbumStatus::Downloaded, false],
        ['Due', 'Martello Finto', AlbumStatus::Downloaded, false],
        ['Cenere finta', 'Eco di Esempio', AlbumStatus::Searching, false],
        ['Volume uno', 'Carla Finta', AlbumStatus::Pending, false],
        ['Nona ora finta', 'Gino Segnaposto', AlbumStatus::Downloading, true],
        ['Disco di prova', 'Bruno Esempio', AlbumStatus::Downloading, false],
    ];

    public function run(): void
    {
        if (! Installation::hasFakeData()) {
            throw new LogicException('I dati finti non entrano nella definitiva: usa la prova o lo sviluppo.');
        }

        Owner::setPassword(self::FAKE_PASSWORD);
        $this->fillInbox(new Inbox, LocalClock::now());
    }

    private function fillInbox(Inbox $inbox, CarbonImmutable $now): void
    {
        foreach (self::TO_CHOOSE as [$title, $artist, $genre, $daysAgo, $scores]) {
            foreach ($scores as $source => $score) {
                $this->review($inbox, $source, $artist, $title, $score, $genre, $now->subDays($daysAgo));
            }
        }

        foreach (self::CHOSEN as $order => [$title, $artist, $status, $isStalled]) {
            $chosenAt = $now->subDays(count(self::CHOSEN) - $order);
            $album = $this->review($inbox, 'Angry Metal Guy', $artist, $title, 4, null, $chosenAt);
            $album->choose($chosenAt);
            $inbox->recordStatus($album, $status, $status === AlbumStatus::Pending ? $chosenAt->addMonthNoOverflow() : null, $isStalled);
        }

        foreach (['Angry Metal Guy', 'Extreminal', 'Last Rites', 'MetalSucks', Reading::LIDARR] as $origin) {
            $inbox->recordReading($origin, true, $now);
        }
    }

    private function review(Inbox $inbox, string $source, string $artist, string $title, ?float $score, ?string $genre, CarbonImmutable $at): Album
    {
        return $inbox->receive(new IncomingReview($source, $artist, $title, 'https://example.org/recensione-finta', $score, $genre), $at);
    }
}
