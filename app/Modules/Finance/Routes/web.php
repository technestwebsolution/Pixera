<?php

use App\Modules\Finance\Http\RequireQuotationPage;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

foreach (['/quotations', '/quotations/new', '/quotations/import', '/quotations/templates', '/quotations/templates/new', '/quotations/templates/{template}/edit', '/quotations/{quotation}', '/quotations/{quotation}/edit'] as $path) {
    $permission = str_contains($path, 'templates/') ? 'quotations.templates' : (str_ends_with($path, '/new') ? 'quotations.create' : (str_ends_with($path, '/edit') ? 'quotations.update' : (str_ends_with($path, '/import') ? 'quotations.import' : 'quotations.view')));
    Route::view($path, 'app')->whereUuid(['quotation', 'template'])->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireQuotationPage::class.':'.$permission]);
}
