<?php

declare(strict_types=1);

use App\Modules\Downloads\Rounds;
use App\Modules\Inbox\Inbox;
use App\Support\LocalClock;
use App\Support\Notices;
use Illuminate\Support\Facades\Schedule;

// Il giro parte ogni minuto da systemd (server/systemd). Ogni lavoro pianificato si aggiunge qui, tranne la
// lettura dei siti: dura minuti, e ha un servizio suo (novita-musica-siti.service).
Schedule::call(Notices::recordJobsRun(...))->everyMinute()->name('segno di vita');
Schedule::call(fn () => new Rounds(new Inbox)->read(LocalClock::now()))->everyFiveMinutes()->name('lettura di Lidarr');
// Dopo la lettura, che dice se Lidarr risponde.
Schedule::call(fn () => new Rounds(new Inbox)->deliver(LocalClock::now()))->everyMinute()->name('consegne a Lidarr');
