<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class HorizonServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap application services.
     */
    public function boot(): void
    {
        Gate::define('viewHorizon', fn (): bool => false);

        $horizon = 'Laravel\\Horizon\\Horizon';
        if (class_exists($horizon) && is_callable([$horizon, 'auth'])) {
            $horizon::auth(fn (): bool => Gate::allows('viewHorizon'));
        }
    }
}
