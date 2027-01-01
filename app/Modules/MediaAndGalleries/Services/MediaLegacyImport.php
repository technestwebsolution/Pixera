<?php

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TableOwnership;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDataVerification;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantResourceRoutes;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/** Explicit maintenance operation; historical shared rows remain intact. */
final class MediaLegacyImport
{
    private const ORDER = ['agency_storage_connections', 'storage_linked_folders', 'galleries', 'storage_objects', 'storage_object_versions', 'gallery_assets', 'asset_variants', 'gallery_subjects', 'gallery_grants', 'media_upload_intents', 'storage_notification_channels', 'storage_oauth_states', 'storage_sync_cursors', 'storage_sync_work_intents', 'face_collections', 'biometric_consents', 'biometric_deletions', 'agency_face_quotas', 'face_asset_index_states', 'face_provider_references', 'face_provider_usage_logs', 'face_sandbox_run_budgets', 'temporary_selfies', 'face_search_sessions', 'face_search_matches'];

    public function __construct(private TenantProvisioning $provisioning, private TenantDataVerification $verification, private TenantResourceRoutes $routes) {}

    public function import(string $agency): array
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled') && ! config('media.tenant_runtime_enabled'), 403);
        if (! app()->isDownForMaintenance() && ! defined('PIXERA_TENANCY_PG_TESTING')) {
            throw new RuntimeException('Controlled application maintenance and paused media workers are required.');
        }
        $central = DB::connection(config('tenancy.central_connection'));

        return $central->transaction(function () use ($central, $agency): array {
            $central->table('agencies')->where('id', $agency)->lockForUpdate()->firstOrFail();
            $tenant = $central->table('tenant_databases')->where('agency_id', $agency)->lockForUpdate()->firstOrFail();
            $version = (int) $tenant->schema_version;
            if ($tenant->status !== 'ready' || $version !== (int) config('tenancy.schema_version') || ! in_array($version, [5, 6, 7], true)) {
                throw new RuntimeException('Media import requires a ready tenant matching a supported media schema.');
            }
            $database = config('database.connections.'.config('tenancy.central_connection').'.database');
            $source = $this->provisioning->operationalConnection(config('tenancy.provisioning.backup_reference') ?: config('tenancy.provisioning.migrator_reference'), $database);
            $target = $this->provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
            $this->verification->identity($target, $tenant);
            $source->exec("SET TIME ZONE 'UTC'");
            $target->exec("SET TIME ZONE 'UTC'");
            $source->beginTransaction();
            $source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $target->beginTransaction();
            try {
                $before = $this->verification->fingerprints($target);
                $expected = $before;
                foreach (self::ORDER as $table) {
                    $expected[$table] = $this->copyTable($source, $target, $table, $agency, $before[$table]);
                }
                $actual = $this->verification->fingerprints($target);
                if ($actual !== $expected) {
                    throw new RuntimeException('Media preservation fingerprints differ.');
                }
                $this->verification->centralReferences($target, $agency);
                $this->indexRoutes($target, $agency);
                $target->commit();
                $source->rollBack();

                return array_intersect_key($actual, array_flip(TableOwnership::MEDIA));
            } catch (\Throwable $error) {
                if ($target->inTransaction()) {
                    $target->rollBack();
                }
                if ($source->inTransaction()) {
                    $source->rollBack();
                }
                throw $error;
            }
        });
    }

    private function copyTable(PDO $source, PDO $target, string $table, string $agency, array $existing): array
    {
        $columns = $table === 'galleries' ? $this->galleryProjection($source, $target, $agency) : '*';
        $query = $source->prepare('SELECT row_to_json(t)::text AS row FROM (SELECT '.$columns.' FROM public."'.$table.'" WHERE agency_id=?) t ORDER BY row_to_json(t)::text COLLATE "C"');
        $query->execute([$agency]);
        $hash = hash_init('sha256');
        $count = 0;
        $insert = $target->prepare('INSERT INTO public."'.$table.'" SELECT * FROM json_populate_record(NULL::public."'.$table.'",CAST(? AS json))');
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            if ($existing['rows'] === 0) {
                $insert->execute([$row['row']]);
            }
            hash_update($hash, $row['row']."\n");
            $count++;
        }
        $expected = ['rows' => $count, 'sha256' => hash_final($hash)];
        if ($existing['rows'] !== 0 && $existing !== $expected) {
            throw new RuntimeException('Media import refuses changed or partially populated tenant records.');
        }

        return $expected;
    }

    /** Serialize in tenant column order. Schema five and six cannot represent a lock or a configured theme. */
    private function galleryProjection(PDO $source, PDO $target, string $agency): string
    {
        $sql = "SELECT column_name FROM information_schema.columns WHERE table_schema='public' AND table_name='galleries' ORDER BY ordinal_position";
        $origin = $source->query($sql)->fetchAll(PDO::FETCH_COLUMN);
        $destination = $target->query($sql)->fetchAll(PDO::FETCH_COLUMN);
        $extra = array_values(array_diff($origin, $destination));
        if (! $destination || array_diff($destination, $origin) || ($extra && $extra !== ['is_locked', 'theme'])) {
            throw new RuntimeException('The gallery schemas are incompatible.');
        }
        if ($extra) {
            $unsupported = $source->prepare('SELECT 1 FROM public.galleries WHERE agency_id=? AND (is_locked IS DISTINCT FROM false OR theme IS NOT NULL) LIMIT 1');
            $unsupported->execute([$agency]);
            if ($unsupported->fetchColumn() !== false) {
                throw new RuntimeException('Upgrade the tenant to schema seven before importing locked or themed galleries.');
            }
        }

        return implode(', ', array_map(static fn (string $column): string => $column === 'theme'
            ? 'theme::jsonb AS theme'
            : '"'.str_replace('"', '""', $column).'"', $destination));
    }

    private function indexRoutes(PDO $target, string $agency): void
    {
        foreach (['galleries' => ['gallery', 'id'], 'gallery_grants' => ['gallery_share', 'share_reference'], 'storage_oauth_states' => ['drive_oauth', 'state_hash'], 'storage_notification_channels' => ['drive_channel', 'external_channel_id']] as $table => [$kind, $column]) {
            foreach ($target->query('SELECT "'.$column.'" FROM public."'.$table.'" WHERE "'.$column.'" IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $reference) {
                $this->routes->remember($kind, $reference, $agency);
            }
        }
        foreach ($target->query('SELECT provider,provider_account_namespace,external_collection_id FROM public.face_collections WHERE external_collection_id IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $collection) {
            $this->routes->remember('face_collection', implode('|', $collection), $agency);
        }
    }
}
