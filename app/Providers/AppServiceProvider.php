<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Installation;
use App\Support\MaskedLogManager;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton('log', fn (Application $app): MaskedLogManager => new MaskedLogManager($app));
    }

    public function boot(): void
    {
        // Una data non cambia sotto le mani di chi l'ha passata: ogni calcolo ne dà una nuova.
        Date::use(CarbonImmutable::class);

        // Un campo scritto male o non letto si vede subito, ovunque. Un collegamento caricato riga per riga
        // ferma sviluppo e prova; nella definitiva è solo lento, e la pagina si apre lo stesso.
        Model::preventSilentlyDiscardingAttributes();
        Model::preventAccessingMissingAttributes();
        Model::preventLazyLoading(Installation::hasFakeData());

        DB::prohibitDestructiveCommands(! Installation::hasFakeData());
    }
}
