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

        $horizon = config('horizon.class', 'Laravel\\Horizon\\Horizon');
        if (is_string($horizon) && class_exists($horizon)) {
            $horizon::auth(fn (): bool => Gate::allows('viewHorizon'));
        }
    }
}
