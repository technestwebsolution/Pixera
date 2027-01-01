<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;

final class TenantProvisioning
{
    public function __construct(private TenantSecrets $secrets, private TenantMigrations $migrations, private TenantDataVerification $verification) {}

    public function reserve(string $agency): string
    {
        return DB::connection(config('tenancy.central_connection'))->transaction(function () use ($agency): string {
            $central = DB::connection(config('tenancy.central_connection'));
            $central->table('agencies')->where('id', $agency)->lockForUpdate()->firstOrFail();
            $existing = $central->table('tenant_databases')->where('agency_id', $agency)->first();
            if ($existing !== null) {
                return $existing->id;
            }
            $id = (string) Str::uuid();
            $central->table('tenant_databases')->insert(['id' => $id, 'agency_id' => $agency,
                'database_name' => 'pixera_tenant_'.str_replace('-', '', $id), 'placement' => 'local',
                'secret_reference' => (string) Str::uuid(), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $central->table('tenant_provisioning_operations')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $id,
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        });
    }

    public function operationalConnection(string $reference, string $database): PDO
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);
        $secret = $this->secrets->readOperational($reference);
        $placement = config('tenancy.placement.local');
        if (! preg_match('/\A[a-z][a-z0-9_]*\z/', $database)
            || ($database !== config('database.connections.'.config('tenancy.central_connection').'.database')
            && ! preg_match('/\A(?:pixera|postgres|pixera_tenant_[a-f0-9]{32}|storix_testing(?:_richa|_brijesh)?)\z/', $database))) {
            throw new RuntimeException('Unapproved operational database identifier.');
        }
        try {
            return new PDO('pgsql:host='.$placement['host'].';port='.$placement['port'].';dbname='.$database.';sslmode='.$placement['sslmode'],
                $secret['username'], $secret['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (\Throwable) {
            throw new RuntimeException('Operational database connection failed.');
        }
    }

    public function provision(string $tenantId, bool $validatePending = false): void
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);
        $central = DB::connection(config('tenancy.central_connection'));
        $lock = $central->selectOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0)) AS acquired', [$tenantId]);
        abort_unless($lock->acquired, 409, 'Tenant provisioning is already running.');
        try {
            $this->runProvisioning($tenantId, $validatePending);
        } finally {
            $central->selectOne('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [$tenantId]);
        }
    }

    private function runProvisioning(string $tenantId, bool $validatePending): void
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);
        $central = DB::connection(config('tenancy.central_connection'));
        $token = (string) Str::uuid();
        $tenant = $central->transaction(function () use ($central, $tenantId, $token, $validatePending): ?object {
            $tenant = $central->table('tenant_databases')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $operation = $central->table('tenant_provisioning_operations')->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();
            if ($validatePending && (! Str::isUuid($tenant->id) || ! Str::isUuid($tenant->agency_id)
                || ! Str::isUuid($tenant->secret_reference) || $tenant->placement !== 'local'
                || $tenant->database_name !== 'pixera_tenant_'.str_replace('-', '', $tenant->id)
                || ! in_array($tenant->status, ['pending', 'failed', 'provisioning', 'migrating', 'verifying'], true)
                || ! in_array($operation->status, ['pending', 'failed', 'provisioning'], true)
                || $operation->attempts >= 3
                || ! $central->table('agencies')->where('id', $tenant->agency_id)->exists())) {
                throw new RuntimeException('Invalid pending tenant operation.');
            }
            if ($tenant->status === 'ready') {
                return null;
            }
            abort_if($operation->lease_expires_at !== null && now()->lessThan($operation->lease_expires_at), 409);
            $central->table('tenant_provisioning_operations')->where('tenant_id', $tenantId)->update([
                'status' => 'provisioning', 'lease_token' => $token, 'lease_expires_at' => now()->addMinutes(15),
                'attempts' => $operation->attempts + 1, 'failure_code' => null, 'updated_at' => now()]);
            $central->table('tenant_databases')->where('id', $tenantId)->update(['status' => 'provisioning', 'failure_code' => null, 'updated_at' => now()]);

            return $tenant;
        });
        if ($tenant === null) {
            return;
        }
        try {
            $this->createResources($tenant);
            $this->state($tenantId, 'migrating');
            $migration = $this->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
            $this->migrations->migrate($migration, $tenant);
            $tenant->schema_version = config('tenancy.schema_version');
            $this->state($tenantId, 'verifying');
            $this->grantAndVerify($migration, $tenant);
            $initial = $tenant->provisioned_at === null ? hash('sha256', json_encode($this->verification->fingerprints($migration), JSON_THROW_ON_ERROR)) : $tenant->initial_fingerprint;
            $central->transaction(function () use ($central, $tenantId, $token, $initial): void {
                $updated = $central->table('tenant_provisioning_operations')->where('tenant_id', $tenantId)->where('lease_token', $token)->update([
                    'status' => 'ready', 'lease_token' => null, 'lease_expires_at' => null, 'updated_at' => now()]);
                if ($updated !== 1) {
                    throw new RuntimeException('Provisioning lease changed.');
                }
                $central->table('tenant_databases')->where('id', $tenantId)->update(['status' => 'ready', 'schema_version' => config('tenancy.schema_version'),
                    'health' => 'verified', 'initial_fingerprint' => $initial, 'provisioned_at' => now(), 'migrated_at' => now(), 'verified_at' => now(), 'updated_at' => now()]);
            });
        } catch (\Throwable) {
            $central->table('tenant_provisioning_operations')->where('tenant_id', $tenantId)->where('lease_token', $token)->update([
                'status' => 'failed', 'failure_code' => 'provisioning_failed', 'lease_token' => null, 'lease_expires_at' => null, 'updated_at' => now()]);
            $central->table('tenant_databases')->where('id', $tenantId)->update(['status' => 'failed', 'health' => 'failed', 'failure_code' => 'provisioning_failed', 'updated_at' => now()]);
            throw new RuntimeException('Tenant provisioning failed; the operation is retryable.');
        }
    }

    private function state(string $tenant, string $state): void
    {
        DB::connection(config('tenancy.central_connection'))->table('tenant_databases')->where('id', $tenant)->update(['status' => $state, 'updated_at' => now()]);
    }

    public function createResources(object $tenant): void
    {
        if (! preg_match('/\Apixera_tenant_[a-f0-9]{32}\z/', $tenant->database_name)) {
            throw new RuntimeException('Invalid generated database identifier.');
        }
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);
        if (! Str::isUuid($tenant->id)) {
            throw new RuntimeException('Invalid logical tenant identifier.');
        }
        $role = 'pixera_tr_'.substr($tenant->database_name, strlen('pixera_tenant_'));
        try {
            $secret = $this->secrets->read($tenant->secret_reference);
        } catch (RuntimeException) {
            $secret = ['username' => $role, 'password' => bin2hex(random_bytes(32)), 'database' => $tenant->database_name];
            $this->secrets->create($tenant->secret_reference, $secret);
        }
        if ($secret['username'] !== $role || $secret['database'] !== $tenant->database_name) {
            throw new RuntimeException('Provisioning secret identity mismatch.');
        }
        $admin = $this->operationalConnection(config('tenancy.provisioning.provisioner_reference'), 'postgres');
        $marker = 'pixera-tenant:'.$tenant->id;
        $find = $admin->prepare("SELECT shobj_description(oid,'pg_authid') FROM pg_roles WHERE rolname=?");
        $find->execute([$role]);
        $existing = $find->fetchColumn();
        if ($existing === false) {
            $admin->exec('CREATE ROLE "'.$role.'" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT PASSWORD '.$admin->quote($secret['password']));
            $admin->exec('COMMENT ON ROLE "'.$role.'" IS '.$admin->quote($marker));
        } elseif ($existing !== $marker) {
            throw new RuntimeException('Role identifier collision.');
        }
        $find = $admin->prepare("SELECT shobj_description(oid,'pg_database') FROM pg_database WHERE datname=?");
        $find->execute([$tenant->database_name]);
        $existing = $find->fetchColumn();
        if ($existing === false) {
            $owner = $this->secrets->readOperational(config('tenancy.provisioning.migrator_reference'))['username'];
            if (! preg_match('/\Apixera_[a-z0-9_]+\z/', $owner)) {
                throw new RuntimeException('Unapproved migration owner.');
            }
            $admin->exec('CREATE DATABASE "'.$tenant->database_name.'" OWNER "'.$owner.'" TEMPLATE template0');
            $admin->exec('COMMENT ON DATABASE "'.$tenant->database_name.'" IS '.$admin->quote($marker));
            $admin->exec('REVOKE ALL ON DATABASE "'.$tenant->database_name.'" FROM PUBLIC');
        } elseif ($existing !== $marker) {
            throw new RuntimeException('Database identifier collision.');
        }
    }

    public function grantAndVerify(PDO $migration, object $tenant): void
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);
        $secret = $this->secrets->read($tenant->secret_reference);
        $role = $secret['username'];
        if ($role !== 'pixera_tr_'.substr($tenant->database_name, strlen('pixera_tenant_'))) {
            throw new RuntimeException('Invalid tenant runtime identity.');
        }
        $migration->exec('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
        $migration->exec('GRANT CONNECT ON DATABASE "'.$tenant->database_name.'" TO "'.$role.'"');
        $migration->exec('GRANT USAGE ON SCHEMA public TO "'.$role.'"');
        foreach ([...TableOwnership::forSchema((int) $tenant->schema_version), 'tenant_business_audit_events', 'tenant_audit_outbox'] as $table) {
            $privileges = $table === 'finance_receipt_sequences' ? 'SELECT, INSERT, UPDATE' : (($table === 'tenant_business_audit_events' || in_array($table, [...TableOwnership::PAYMENTS, ...TableOwnership::CASHBOOK, 'workforce_task_history', 'workforce_task_documents'], true)) ? 'SELECT, INSERT' : ($table === 'workforce_tasks' ? 'SELECT, INSERT, UPDATE' : 'SELECT, INSERT, UPDATE, DELETE'));
            $migration->exec('REVOKE ALL ON TABLE public."'.$table.'" FROM "'.$role.'"');
            $migration->exec('GRANT '.$privileges.' ON TABLE public."'.$table.'" TO "'.$role.'"');
        }
        $migration->exec('GRANT SELECT ON public.tenant_identity, public.tenant_migrations TO "'.$role.'"');
        if (config('tenancy.provisioning.backup_reference')) {
            $backup = $this->secrets->readOperational(config('tenancy.provisioning.backup_reference'))['username'];
            if (! preg_match('/\Apixera_[a-z0-9_]+\z/', $backup)) {
                throw new RuntimeException('Invalid backup identity.');
            }
            $migration->exec('GRANT CONNECT ON DATABASE "'.$tenant->database_name.'" TO "'.$backup.'"');
            $migration->exec('GRANT USAGE ON SCHEMA public TO "'.$backup.'"');
            $migration->exec('GRANT SELECT ON ALL TABLES IN SCHEMA public TO "'.$backup.'"');
            $migration->exec('GRANT SELECT ON ALL SEQUENCES IN SCHEMA public TO "'.$backup.'"');
        }
        $placement = config('tenancy.placement.local');
        $runtime = new PDO('pgsql:host='.$placement['host'].';port='.$placement['port'].';dbname='.$tenant->database_name.';sslmode='.$placement['sslmode'], $role, $secret['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $identity = $runtime->query('SELECT tenant_id, agency_id, schema_version FROM public.tenant_identity WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $privileges = $runtime->query("SELECT rolsuper,rolcreatedb,rolcreaterole,has_schema_privilege(current_user,'public','CREATE') AS schema_create,has_database_privilege(current_user,current_database(),'TEMP') AS temporary_create FROM pg_roles WHERE rolname=current_user")->fetch(PDO::FETCH_ASSOC);
        if ($identity['tenant_id'] !== $tenant->id || $identity['agency_id'] !== $tenant->agency_id || (int) $identity['schema_version'] !== (int) $tenant->schema_version
            || $privileges['rolsuper'] || $privileges['rolcreatedb'] || $privileges['rolcreaterole'] || $privileges['schema_create'] || $privileges['temporary_create']) {
            throw new RuntimeException('Tenant verification failed.');
        }
    }
}
