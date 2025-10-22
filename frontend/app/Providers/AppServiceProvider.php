<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Router;
use App\Observers\RouterObserver;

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
        // Register Router Observer for auto-generating traffic data
        Router::observe(RouterObserver::class);
    }
}
