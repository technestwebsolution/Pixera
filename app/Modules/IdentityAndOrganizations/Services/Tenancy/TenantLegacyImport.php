<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

final class TenantLegacyImport
{
    public function __construct(private TenantProvisioning $provisioning, private TenantDataVerification $verification) {}

    public function import(string $agency): array
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);
        if (! app()->isDownForMaintenance() && ! defined('PIXERA_TENANCY_PG_TESTING')) {
            throw new RuntimeException('Controlled application maintenance is required for legacy import.');
        }
        $central = DB::connection(config('tenancy.central_connection'));

        return $central->transaction(function () use ($central, $agency): array {
            $central->table('agencies')->where('id', $agency)->lockForUpdate()->firstOrFail();
            $tenant = $central->table('tenant_databases')->where('agency_id', $agency)->lockForUpdate()->firstOrFail();
            if ($tenant->status !== 'ready' || $tenant->legacy_imported_at !== null || ! $tenant->initial_fingerprint) {
                throw new RuntimeException('Legacy import requires a newly provisioned, unmodified tenant.');
            }
            $database = config('database.connections.'.config('tenancy.central_connection').'.database');
            $source = $this->provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $database);
            $target = $this->provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
            $this->verification->identity($target, $tenant);
            $actual = hash('sha256', json_encode($this->verification->fingerprints($target), JSON_THROW_ON_ERROR));
            if (! hash_equals($tenant->initial_fingerprint, $actual)) {
                throw new RuntimeException('Tenant already contains changed business data.');
            }
            $central->table('tenant_databases')->where('id', $tenant->id)->update(['status' => 'maintenance', 'updated_at' => now()]);
            $proof = $this->copy($source, $target, $agency);
            $this->verification->centralReferences($target, $agency);
            $central->table('tenant_databases')->where('id', $tenant->id)->update(['status' => 'ready', 'initial_fingerprint' => null, 'legacy_imported_at' => now(), 'verified_at' => now(), 'updated_at' => now()]);

            return $proof;
        });
    }

    private function copy(PDO $source, PDO $target, string $agency): array
    {
        $source->exec("SET TIME ZONE 'UTC'");
        $target->exec("SET TIME ZONE 'UTC'");
        $source->beginTransaction();
        $source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
        $target->beginTransaction();
        try {
            $target->exec('DELETE FROM public.agency_settings');
            $expected = [];
            foreach ([...TableOwnership::BASE_TENANT, 'tenant_business_audit_events'] as $table) {
                $legacy = $table === 'tenant_business_audit_events' ? 'identity_audit_events' : $table;
                $query = $source->prepare('SELECT row_to_json(t)::text AS row FROM public."'.$legacy.'" t WHERE agency_id=? ORDER BY row_to_json(t)::text COLLATE "C"');
                $query->execute([$agency]);
                $context = hash_init('sha256');
                $count = 0;
                $insert = $target->prepare('INSERT INTO public."'.$table.'" SELECT * FROM json_populate_record(NULL::public."'.$table.'",CAST(? AS json))');
                while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
                    if ($legacy === 'identity_audit_events' && ! TableOwnership::businessEvent(json_decode($row['row'], true, 512, JSON_THROW_ON_ERROR)['event'])) {
                        continue;
                    }
                    $insert->execute([$row['row']]);
                    hash_update($context, $row['row']."\n");
                    $count++;
                }
                $expected[$table] = ['rows' => $count, 'sha256' => hash_final($context)];
            }
            if ((int) $target->query('SELECT schema_version FROM tenant_identity WHERE id=1')->fetchColumn() >= 2) {
                foreach (TableOwnership::PAYMENTS as $table) {
                    $expected[$table] = ['rows' => 0, 'sha256' => hash('sha256', '')];
                }
                $actual = $this->verification->fingerprints($target);
                $expected = array_replace($actual, $expected);
            }
            if ($this->verification->fingerprints($target) !== $expected) {
                throw new RuntimeException('Legacy data preservation fingerprints differ.');
            }
            $this->verification->centralReferences($target, $agency);
            $target->commit();
            $source->rollBack();

            return $expected;
        } catch (\Throwable $error) {
            if ($target->inTransaction()) {
                $target->rollBack();
            }
            if ($source->inTransaction()) {
                $source->rollBack();
            }
            throw $error;
        }
    }
}
