<?php

use App\Modules\IdentityAndOrganizations\Http\Controllers\BrandPreferencesController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\CoverPhotoController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\MasterListController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\NotificationPreferencesController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\WatermarkPreferencesController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireSettingsScope;
use App\Modules\IdentityAndOrganizations\Services\SettingsCatalog;
use Illuminate\Support\Facades\Route;

// Included only inside the existing authenticated agency administration group.
if (config('identity.settings_configuration_enabled') === true) {
    Route::prefix('settings')->middleware(RequireSettingsScope::class)->group(function (): void {
        foreach (['studio' => BrandPreferencesController::class, 'watermark' => WatermarkPreferencesController::class] as $path => $controller) {
            Route::get($path, [$controller, 'show'])->middleware(RequireAgencyPermission::class.':agency.settings.view');
            Route::patch($path, [$controller, 'update'])->middleware(RequireAgencyPermission::class.':agency.settings.update');
        }
        Route::get('notifications', [NotificationPreferencesController::class, 'show']);
        Route::patch('notifications', [NotificationPreferencesController::class, 'update']);
        Route::get('studio/cover', [CoverPhotoController::class, 'show'])->middleware(RequireAgencyPermission::class.':agency.settings.view');
        Route::post('studio/cover', [CoverPhotoController::class, 'store'])->middleware(RequireAgencyPermission::class.':agency.settings.update');
        Route::delete('studio/cover', [CoverPhotoController::class, 'destroy'])->middleware(RequireAgencyPermission::class.':agency.settings.update');
        Route::get('lists/{category}', [MasterListController::class, 'index'])->whereIn('category', SettingsCatalog::LIST_CATEGORIES)->middleware(RequireAgencyPermission::class.':agency.settings.view');
        Route::post('lists/{category}', [MasterListController::class, 'store'])->whereIn('category', SettingsCatalog::LIST_CATEGORIES)->middleware(RequireAgencyPermission::class.':agency.settings.update');
        Route::patch('lists/{category}/{item}', [MasterListController::class, 'update'])->whereIn('category', SettingsCatalog::LIST_CATEGORIES)->whereUuid('item')->middleware(RequireAgencyPermission::class.':agency.settings.update');
    });
}
