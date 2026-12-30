<?php

declare(strict_types=1);

namespace App\Modules\Sources;

use Carbon\CarbonImmutable;

/** Un sito di recensioni: dove si legge e come si capisce. Che cosa farne lo decide Reader. */
interface Source
{
    /** Il nome che si vede nella lista. */
    public function name(): string;

    /**
     * Gli articoli, dal più recente. Ogni pagina si chiede solo quando serve: chi legge si ferma quando è
     * arrivato abbastanza indietro.
     *
     * @param  CarbonImmutable  $since  prima di questo giorno gli articoli non entrano
     * @return iterable<int, list<Article>>
     */
    public function pages(CarbonImmutable $since): iterable;
}
