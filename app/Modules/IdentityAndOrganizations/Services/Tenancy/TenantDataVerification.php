<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

final class TenantDataVerification
{
    /** @return array<string,array{rows:int,sha256:string}> */
    public function fingerprints(PDO $connection): array
    {
        $connection->exec("SET TIME ZONE 'UTC'");
        $result = [];
        foreach ([...TableOwnership::forSchema((int) $connection->query('SELECT schema_version FROM public.tenant_identity WHERE id=1')->fetchColumn()), 'tenant_business_audit_events'] as $table) {
            $context = hash_init('sha256');
            $count = 0;
            $rows = $connection->query('SELECT row_to_json(t)::text AS row FROM public."'.$table.'" t ORDER BY row_to_json(t)::text COLLATE "C"');
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                hash_update($context, $row['row']."\n");
                $count++;
            }
            $result[$table] = ['rows' => $count, 'sha256' => hash_final($context)];
        }

        return $result;
    }

    public function centralReferences(PDO $tenant, string $agency): void
    {
        $central = DB::connection(config('tenancy.central_connection'));
        foreach ([...TableOwnership::forSchema((int) $tenant->query('SELECT schema_version FROM public.tenant_identity WHERE id=1')->fetchColumn()), 'tenant_business_audit_events'] as $table) {
            $columns = $tenant->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema='public' AND table_name=?");
            $columns->execute([$table]);
            foreach ($columns->fetchAll(PDO::FETCH_COLUMN) as $column) {
                $kind = in_array($column, ['created_by', 'updated_by', 'actor_id', 'actor_user_id', 'author_id', 'connected_by_user_id', 'initiated_by_user_id', 'user_id'], true) ? 'user'
                    : (in_array($column, ['membership_id', 'assigned_membership_id', 'responsible_id'], true) ? 'member' : null);
                if ($kind === null) {
                    continue;
                }
                $values = $tenant->query('SELECT DISTINCT "'.$column.'" FROM public."'.$table.'" WHERE "'.$column.'" IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
                foreach (array_chunk($values, 500) as $batch) {
                    $valid = $kind === 'user' ? $central->table('users')->whereIn('id', $batch)->count()
                        : $central->table('agency_memberships')->where('agency_id', $agency)->whereIn('id', $batch)->count();
                    if ($valid !== count($batch)) {
                        throw new RuntimeException('Tenant central-reference reconciliation failed.');
                    }
                }
            }
        }
    }

    public function identity(PDO $connection, object $tenant): void
    {
        $name = $connection->query('SELECT current_database()')->fetchColumn();
        $marker = $connection->query('SELECT tenant_id,agency_id,schema_version,generation FROM public.tenant_identity WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if ($name !== $tenant->database_name || ! $marker || $marker['tenant_id'] !== $tenant->id || $marker['agency_id'] !== $tenant->agency_id
            || (int) $marker['schema_version'] !== (int) $tenant->schema_version || (int) $marker['generation'] !== (int) $tenant->generation) {
            throw new RuntimeException('Tenant database identity verification failed.');
        }
    }
}
