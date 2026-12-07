<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap application services.
     */
    public function boot(): void
    {
        parent::boot();

        Horizon::auth(fn() => Gate::allows('viewHorizon'));
    }

    /**
     * Register the Horizon authorization gate.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn() => false);
    }
}
