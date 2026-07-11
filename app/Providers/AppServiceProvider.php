<?php

namespace App\Providers;

use App\Flights\Scraping\ScrapingBeeProvider;
use App\Flights\Scraping\ScrapingProviderInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ScrapingProviderInterface::class, ScrapingBeeProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
