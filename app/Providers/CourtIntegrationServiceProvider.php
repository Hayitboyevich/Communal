<?php

namespace App\Providers;

use App\Infrastructure\ExternalApis\CourtIntegrationProvider;
use GuzzleHttp\Client;
use Illuminate\Support\ServiceProvider;

class CourtIntegrationServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(CourtIntegrationProvider::class, function () {
            return new CourtIntegrationProvider(new Client([
                'base_uri' => config('services.court_integration.dev_url')
//                'base_uri' => config('services.court_integration.main_url')
            ]));
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
