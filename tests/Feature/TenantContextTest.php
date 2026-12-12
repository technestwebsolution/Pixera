<?php

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('fails closed before tenant SQL when no verified member context exists', function () {
    config(['tenancy.enabled' => true]);
    expect(fn () => app(TenantContext::class)->connection())->toThrow(HttpException::class);
    expect(fn () => TenantDatabase::table('crm_clients')->count())->toThrow(HttpException::class);
});

it('rejects provisioning from ordinary runtime processes before any database operation', function () {
    config(['tenancy.provisioning.enabled' => false]);
    expect(fn () => app(TenantProvisioning::class)->provision('untrusted'))->toThrow(HttpException::class);
});

it('clears tenant context even when no connection was established', function () {
    $context = app(TenantContext::class);
    $context->clear();
    expect(config('database.connections.tenant'))->toBeNull();
    expect(fn () => $context->agency())->toThrow(HttpException::class);
});
