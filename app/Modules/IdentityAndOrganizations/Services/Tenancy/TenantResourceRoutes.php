<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Placement metadata only: callers must still authorize the actual resource inside its tenant. */
final class TenantResourceRoutes
{
    public const KINDS = ['gallery_share', 'gallery', 'drive_oauth', 'drive_channel', 'face_collection', 'face_deletion'];

    public function remember(string $kind, string $key, string $agency): void
    {
        abort_unless(in_array($kind, self::KINDS, true) && $key !== '' && Str::isUuid($agency), 500);
        $hash = hash('sha256', $key);
        $central = DB::connection(config('tenancy.central_connection'));
        $central->table('tenant_resource_routes')->insertOrIgnore(['id' => (string) Str::uuid(), 'agency_id' => $agency, 'resource_kind' => $kind, 'resource_hash' => $hash, 'created_at' => now('UTC')]);
        $mapped = $central->table('tenant_resource_routes')->where('resource_kind', $kind)->where('resource_hash', $hash)->value('agency_id');
        abort_unless($mapped === $agency, 409, 'This resource reference is already mapped to a different studio.');
    }

    public function resolve(string $kind, string $key): ?object
    {
        if (! in_array($kind, self::KINDS, true) || $key === '') {
            return null;
        }

        return DB::connection(config('tenancy.central_connection'))->table('tenant_resource_routes as r')
            ->join('tenant_databases as t', 't.agency_id', '=', 'r.agency_id')->join('agencies as a', 'a.id', '=', 'r.agency_id')
            ->where('r.resource_kind', $kind)->where('r.resource_hash', hash('sha256', $key))->where('a.status', 'active')->where('t.status', 'ready')
            ->where('t.schema_version', config('tenancy.schema_version'))->first(['r.agency_id', 't.generation']);
    }
}
