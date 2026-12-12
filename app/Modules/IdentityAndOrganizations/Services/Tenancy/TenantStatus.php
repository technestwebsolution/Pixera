<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Illuminate\Support\Facades\DB;

final class TenantStatus
{
    /** @return array<string,array<string,mixed>> */
    public function many(array $agencies): array
    {
        if (! config('tenancy.enabled') || $agencies === []) {
            return [];
        }
        $result = [];
        foreach (DB::connection(config('tenancy.central_connection'))->table('tenant_databases')->whereIn('agency_id', $agencies)->get(['agency_id', 'status', 'schema_version', 'generation', 'health', 'verified_at', 'last_backup_at', 'failure_code']) as $row) {
            $result[$row->agency_id] = ['status' => $row->status === 'ready' && (int) $row->schema_version !== config('tenancy.schema_version') ? 'incompatible' : $row->status,
                'schema_version' => (int) $row->schema_version, 'generation' => (int) $row->generation,
                'health' => $row->health, 'last_verified_at' => $row->verified_at, 'last_backup_at' => $row->last_backup_at,
                'failure_code' => $row->failure_code];
        }

        return $result;
    }

    public function one(string $agency): ?array
    {
        return config('tenancy.enabled') ? ($this->many([$agency])[$agency] ?? ['status' => 'pending', 'generation' => 0, 'health' => 'unknown']) : null;
    }
}
