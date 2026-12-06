<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tarifs et réglages modifiés par le Directeur (page « Tarifs & réglages ») : ils remplacent le fichier .env.
        // Pas pendant « config:cache » / « optimize », pour que le cache garde les valeurs du fichier .env.
        $commande = $this->app->runningInConsole() ? ($_SERVER['argv'][1] ?? null) : null;
        if (! in_array($commande, ['config:cache', 'optimize'], true)) {
            $this->app->make(\App\Services\ReglagesService::class)->appliquer();
        }
    }
}
