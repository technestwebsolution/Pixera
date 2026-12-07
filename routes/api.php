<?php

use Illuminate\Support\Facades\Route;

// The starter /api/user route is superseded by the versioned identity resource.
// Do not enable identity endpoints before the exact database activation is approved.
if (config('identity.runtime_enabled') === true) {
    Route::middleware('web')->prefix('v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
}

if (config('platform.enabled') === true) {
    Route::middleware('web')->prefix('v1/platform')->group(app_path('Modules/IdentityAndOrganizations/Routes/platform.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('workforce.enabled')) {
    Route::middleware('web')->prefix('v1/workforce')->group(app_path('Modules/Workforce/Routes/api.php'));
}
