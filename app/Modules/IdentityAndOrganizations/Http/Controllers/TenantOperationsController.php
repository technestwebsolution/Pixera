<?php

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Jobs\ProvisionTenantDatabase;
use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Services\PlatformAccess;
use App\Modules\IdentityAndOrganizations\Services\PlatformAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TenantOperationsController
{
    public function retry(Request $request, string $agency, PlatformAccess $access, PlatformAudit $audit, TenantProvisioning $provisioning): JsonResponse
    {
        abort_unless(config('tenancy.enabled'), 404);
        abort_unless($request->header('X-Pixera-Platform-Agency') === $agency, 409);
        abort_if(array_diff(array_keys($request->all()), ['reason']) !== [], 422);
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $actor = $request->attributes->get(PlatformContext::class);
        $access->mutate($actor, 'platform.agencies.update', function () use ($actor, $agency, $input, $audit, $provisioning): void {
            $central = DB::connection(config('tenancy.central_connection'));
            $id = $provisioning->reserve($agency);
            $tenant = $central->table('tenant_databases')->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_unless($tenant->status === 'failed', 409);
            $operation = $central->table('tenant_provisioning_operations')->where('tenant_id', $id)->lockForUpdate()->firstOrFail();
            abort_if($operation->lease_expires_at !== null && now()->lessThan($operation->lease_expires_at), 409);
            $central->table('tenant_databases')->where('id', $id)->update(['status' => 'pending', 'failure_code' => null, 'updated_at' => now()]);
            $central->table('tenant_provisioning_operations')->where('tenant_id', $id)->update(['status' => 'pending', 'attempts' => 0, 'lease_token' => null, 'lease_expires_at' => null, 'failure_code' => null, 'updated_at' => now()]);
            $audit->record($actor, 'platform.tenant.provisioning_retried', 'agency', $agency, $agency, ['reason' => $input['reason'], 'previous_attempts' => $operation->attempts]);
            $central->afterCommit(function () use ($id): void {
                try {
                    ProvisionTenantDatabase::dispatch($id);
                } catch (\Throwable) {
                    logger()->warning('Tenant retry remains durably pending; the provisioning worker will recover it.');
                }
            });
        });

        return response()->json(['data' => app(TenantStatus::class)->one($agency)], 202);
    }
}
