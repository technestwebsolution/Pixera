<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use PDO;
use RuntimeException;

final class TenantMigrations
{
    /** @param object{agency_id:string,id:string,generation:int} $tenant */
    public function migrate(PDO $connection, object $tenant): void
    {
        $connection->exec('SET TIME ZONE \'UTC\'');
        $connection->exec('SET search_path TO public');
        $connection->exec("SET lock_timeout='5s'; SET statement_timeout='60s'");
        $connection->beginTransaction();
        try {
            $connection->exec('SELECT pg_advisory_xact_lock(72439811)');
            $connection->exec('CREATE TABLE IF NOT EXISTS public.tenant_migrations (version integer PRIMARY KEY, checksum varchar(64) NOT NULL, applied_at timestamptz NOT NULL DEFAULT now())');
            $sql = require database_path('tenant-migrations/0001_business_schema.php');
            $hash = hash('sha256', $sql);
            $previous = $connection->query('SELECT checksum FROM public.tenant_migrations WHERE version=1')->fetchColumn();
            if ($previous !== false) {
                if (! hash_equals($previous, $hash)) {
                    throw new RuntimeException('Tenant migration checksum changed.');
                }
                $this->upgrade($connection, $tenant);
                $connection->commit();

                return;
            }
            $connection->exec($sql);
            $connection->exec('SET search_path TO public');
            $connection->exec('CREATE TABLE public.tenant_identity (id integer PRIMARY KEY CHECK(id=1), tenant_id uuid NOT NULL, agency_id uuid NOT NULL, schema_version integer NOT NULL, generation bigint NOT NULL)');
            $insert = $connection->prepare('INSERT INTO public.tenant_identity VALUES (1,?,?,1,?)');
            $insert->execute([$tenant->id, $tenant->agency_id, $tenant->generation]);
            foreach ([...TableOwnership::BASE_TENANT, 'tenant_business_audit_events'] as $table) {
                $connection->exec('ALTER TABLE public."'.$table.'" ADD CONSTRAINT tenant_agency_guard CHECK (agency_id = '.$connection->quote($tenant->agency_id).'::uuid)');
            }
            $connection->exec('ALTER TABLE public.tenant_business_audit_events ALTER COLUMN agency_id SET NOT NULL');
            $connection->exec('CREATE TABLE public.tenant_audit_outbox (id uuid PRIMARY KEY, agency_id uuid NOT NULL, payload jsonb NOT NULL, created_at timestamptz NOT NULL DEFAULT now(), published_at timestamptz, FOREIGN KEY (id) REFERENCES public.tenant_business_audit_events(id), CHECK (agency_id = '.$connection->quote($tenant->agency_id).'::uuid))');
            $connection->exec('CREATE INDEX tenant_audit_outbox_pending ON public.tenant_audit_outbox (created_at,id) WHERE published_at IS NULL');
            $insert = $connection->prepare('INSERT INTO public.agency_settings (agency_id) VALUES (?)');
            $insert->execute([$tenant->agency_id]);
            $insert = $connection->prepare('INSERT INTO public.tenant_migrations (version,checksum) VALUES (1,?)');
            $insert->execute([$hash]);
            $this->upgrade($connection, $tenant);
            $connection->commit();
        } catch (\Throwable $error) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $error;
        }
    }

    private function upgrade(PDO $connection, object $tenant): void
    {
        if (config('tenancy.schema_version') < 2) {
            return;
        }
        $sql = require database_path('tenant-migrations/0002_payments.php');
        $hash = hash('sha256', $sql);
        $old = $connection->query('SELECT checksum FROM public.tenant_migrations WHERE version=2')->fetchColumn();
        if ($old !== false) {
            if (! hash_equals($old, $hash)) {
                throw new RuntimeException('Payments migration checksum changed.');
            }

            return;
        }
        $connection->exec($sql);
        foreach (TableOwnership::PAYMENTS as $table) {
            $connection->exec('ALTER TABLE public."'.$table.'" ADD CONSTRAINT tenant_agency_guard CHECK (agency_id = '.$connection->quote($tenant->agency_id).'::uuid)');
        }
        $connection->exec('UPDATE public.tenant_identity SET schema_version=2 WHERE id=1');
        $statement = $connection->prepare('INSERT INTO public.tenant_migrations(version,checksum) VALUES(2,?)');
        $statement->execute([$hash]);
    }
}
