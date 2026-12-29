<?php

declare(strict_types=1);

use App\Support\Notices;
use Illuminate\Support\Facades\Schedule;

// Il giro parte ogni minuto da systemd (server/systemd). Ogni lavoro pianificato si aggiunge qui.
Schedule::call(Notices::recordJobsRun(...))->everyMinute()->name('segno di vita');
