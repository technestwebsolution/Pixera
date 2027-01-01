<?php

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantSecrets;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('denies operational secret access in ordinary runtime processes', function () {
    config(['tenancy.provisioning.enabled' => false]);

    expect(fn () => app(TenantSecrets::class)->readOperational('invalid'))->toThrow(HttpException::class);
});

it('requires separate operational storage when the shared vault is enabled', function () {
    config([
        'tenancy.provisioning.enabled' => true,
        'tenancy.shared_runtime_vault' => true,
        'tenancy.operational_secret_root' => null,
    ]);

    expect(fn () => app(TenantSecrets::class)->readOperational('11111111-1111-4111-8111-111111111111'))
        ->toThrow(RuntimeException::class, 'Separate operational secret storage is required.');
});

it('rejects an unsafe shared vault before writing a secret', function () {
    config(['tenancy.shared_runtime_vault' => true, 'tenancy.secret_root' => sys_get_temp_dir()]);

    expect(fn () => app(TenantSecrets::class)->create('11111111-1111-4111-8111-111111111111', [
        'username' => 'test', 'password' => str_repeat('x', 4), 'database' => 'test',
    ]))->toThrow(RuntimeException::class, 'Tenant secret root has unsafe permissions.');
});
