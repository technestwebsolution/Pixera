<?php

use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantResourceRoutes;
use App\Modules\MediaAndGalleries\Models\Gallery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

it('stores only hashed placement references and prevents reassignment between studios', function () {
    config(['tenancy.central_connection' => 'sqlite']);
    foreach (['first', 'second'] as $name) {
        (new RegisterAgency)->execute(['full_name' => 'Synthetic owner', 'agency_name' => 'Synthetic '.$name, 'email' => $name.'-route@example.test', 'password' => 'synthetic-test-password']);
    }
    $agencies = Agency::query()->pluck('id');
    $routes = app(TenantResourceRoutes::class);
    $reference = 'synthetic-share-'.Str::random(32);
    $routes->remember('gallery_share', $reference, $agencies[0]);
    $routes->remember('gallery_share', $reference, $agencies[0]);
    expect(DB::table('tenant_resource_routes')->count())->toBe(1)
        ->and(DB::table('tenant_resource_routes')->value('resource_hash'))->toBe(hash('sha256', $reference));
    expect(fn () => $routes->remember('gallery_share', $reference, $agencies[1]))->toThrow(HttpException::class);
    expect(DB::table('tenant_resource_routes')->value('agency_id'))->toBe($agencies[0]);
    expect($routes->resolve('unknown', $reference))->toBeNull();
});

it('fails closed when tenant media is enabled without trusted placement context', function () {
    config(['tenancy.enabled' => true, 'media.tenant_runtime_enabled' => true]);
    expect(fn () => Gallery::query()->count())->toThrow(HttpException::class);
});
