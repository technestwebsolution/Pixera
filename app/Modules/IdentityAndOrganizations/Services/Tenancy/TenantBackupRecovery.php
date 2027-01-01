<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use PharData;
use RuntimeException;
use Symfony\Component\Process\Process;

final class TenantBackupRecovery
{
    public function __construct(private TenantProvisioning $provisioning, private TenantSecrets $secrets, private TenantDataVerification $verification) {}

    private function central(): Connection
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);

        return DB::connection(config('tenancy.central_connection'));
    }

    private function directory(string $id, bool $create = false): string
    {
        if (! Str::isUuid($id)) {
            throw new RuntimeException('Invalid private backup identifier.');
        }
        $root = config('tenancy.backup_root');
        if (is_link($root)) {
            throw new RuntimeException('Unsafe backup root.');
        }
        if (! is_dir($root) && ! mkdir($root, 0700, true)) {
            throw new RuntimeException('Backup storage unavailable.');
        }
        $path = $root.'/'.$id;
        if ($create && ! mkdir($path, 0700)) {
            throw new RuntimeException('Backup identifier already exists.');
        }
        if (! is_dir($path) || is_link($path)) {
            throw new RuntimeException('Private backup unavailable.');
        }

        return $path;
    }

    private function freeze(string $agency): object
    {
        return $this->central()->transaction(function () use ($agency): object {
            $central = $this->central();
            $central->table('agencies')->where('id', $agency)->lockForUpdate()->firstOrFail();
            $tenant = $central->table('tenant_databases')->where('agency_id', $agency)->lockForUpdate()->firstOrFail();
            if ($tenant->status !== 'ready') {
                throw new RuntimeException('An available tenant is required.');
            }
            $central->table('tenant_databases')->where('id', $tenant->id)->update(['status' => 'maintenance', 'updated_at' => now()]);

            return $tenant;
        });
    }

    private function release(object $tenant, string $status = 'ready'): void
    {
        $this->central()->table('tenant_databases')->where('id', $tenant->id)->where('generation', $tenant->generation)
            ->where('status', 'maintenance')->update(['status' => $status, 'updated_at' => now()]);
    }

    private function process(array $arguments, string $reference, string $database): void
    {
        $secret = $this->secrets->readOperational($reference);
        $placement = config('tenancy.placement.local');
        $process = new Process($arguments, base_path(), ['PGHOST' => $placement['host'], 'PGPORT' => (string) $placement['port'],
            'PGDATABASE' => $database, 'PGUSER' => $secret['username'], 'PGPASSWORD' => $secret['password'], 'PGSSLMODE' => $placement['sslmode']]);
        $process->setTimeout(180);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Private database archive operation failed.');
        }
    }

    /** @return array<string,array{disk:string,path:string,sha256:string}> */
    private function files(PDO $connection, string $agency): array
    {
        $files = [];
        $specification = ['agency_settings' => 'cover_path', 'finance_quote_documents' => 'path', 'booking_documents' => 'path'];
        if ((int) $connection->query('SELECT schema_version FROM tenant_identity WHERE id=1')->fetchColumn() >= 2) {
            $specification['finance_payment_documents'] = 'path';
        }
        if ((int) $connection->query('SELECT schema_version FROM tenant_identity WHERE id=1')->fetchColumn() >= 3) {
            $specification['finance_expense_documents'] = 'path';
        }
        if ((int) $connection->query('SELECT schema_version FROM tenant_identity WHERE id=1')->fetchColumn() >= 4) {
            $specification['workforce_task_documents'] = 'path';
        }
        foreach ($specification as $table => $column) {
            foreach ($connection->query('SELECT DISTINCT "'.$column.'" FROM public."'.$table.'" WHERE "'.$column.'" IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $path) {
                $disk = str_starts_with($path, 'agencies/') ? config('identity.logo_disk', 'local') : 'local';
                $files[$disk.'/'.$path] = $this->file($disk, $path, $agency);
            }
        }
        if ((int) $connection->query('SELECT schema_version FROM tenant_identity WHERE id=1')->fetchColumn() >= 5) {
            foreach (['storage_objects', 'storage_object_versions'] as $table) {
                foreach ($connection->query('SELECT DISTINCT private_storage_path FROM public."'.$table.'" WHERE private_storage_path IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $path) {
                    $disk = config('media.storage.private_disk', 'local');
                    $files[$disk.'/'.$path] = $this->file($disk, $path, $agency);
                }
            }
            foreach ($connection->query('SELECT DISTINCT disk,storage_path FROM public.asset_variants WHERE status=\'ready\'')->fetchAll(PDO::FETCH_ASSOC) as $variant) {
                $files[$variant['disk'].'/'.$variant['storage_path']] = $this->file($variant['disk'], $variant['storage_path'], $agency);
            }
        }
        $logo = $this->central()->table('agencies')->where('id', $agency)->value('logo_path');
        if ($logo) {
            $disk = config('identity.logo_disk', 'local');
            $files[$disk.'/'.$logo] = $this->file($disk, $logo, $agency);
        }

        return $files;
    }

    private function file(string $disk, string $path, string $agency): array
    {
        $prefixes = ['agencies/'.$agency.'/', 'quotations/'.$agency.'/', 'bookings/'.$agency.'/', 'payments/'.$agency.'/', 'cashbook/'.$agency.'/', 'tasks/'.$agency.'/', 'private-media/agencies/'.$agency.'/', trim((string) config('media.storage.thumbnail_directory', 'media-cache'), '/').'/'.$agency.'/'];
        if (! in_array($disk, ['local', 'public'], true) || str_contains($path, '..')
            || ! array_filter($prefixes, fn ($prefix) => str_starts_with($path, $prefix))) {
            throw new RuntimeException('Unsafe agency media reference.');
        }
        $root = realpath(config('filesystems.disks.'.$disk.'.root'));
        $file = Storage::disk($disk)->path($path);
        $real = realpath($file);
        if (! $root || ! $real || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR) || is_link($file) || ! is_file($file)) {
            throw new RuntimeException('Agency media unavailable.');
        }

        return ['disk' => $disk, 'path' => $path, 'sha256' => hash_file('sha256', $file)];
    }

    public function backup(string $agency): string
    {
        $tenant = $this->freeze($agency);
        $id = (string) Str::uuid();
        try {
            $path = $this->directory($id, true);
            $connection = $this->provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
            $this->verification->identity($connection, $tenant);
            $fingerprints = $this->verification->fingerprints($connection);
            $files = $this->files($connection, $agency);
            $reference = config('tenancy.provisioning.backup_reference') ?: config('tenancy.provisioning.migrator_reference');
            $this->process([config('tenancy.tools.pg_dump'), '--format=custom', '--no-owner', '--no-privileges', '--file='.$path.'/database.dump'], $reference, $tenant->database_name);
            $archive = new PharData($path.'/media.tar');
            foreach ($files as $name => $file) {
                $archive->addFile(Storage::disk($file['disk'])->path($file['path']), $name);
            }
            unset($archive);
            if (! is_file($path.'/media.tar')) {
                $archive = new PharData($path.'/media.tar');
                $archive->addFromString('EMPTY', 'No referenced agency media.');
                unset($archive);
            }
            $manifest = ['format' => 1, 'id' => $id, 'tenant_id' => $tenant->id, 'agency_id' => $agency,
                'database_name' => $tenant->database_name, 'schema_version' => $tenant->schema_version, 'generation' => $tenant->generation,
                'created_at' => gmdate('c'), 'fingerprints' => $fingerprints, 'files' => $files,
                'database_sha256' => hash_file('sha256', $path.'/database.dump'), 'media_sha256' => hash_file('sha256', $path.'/media.tar')];
            file_put_contents($path.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            foreach (glob($path.'/*') as $file) {
                chmod($file, 0600);
            }
            $this->central()->table('tenant_databases')->where('id', $tenant->id)->update(['last_backup_reference' => $id, 'last_backup_at' => now(), 'updated_at' => now()]);

            return $id;
        } finally {
            $this->release($tenant);
        }
    }

    private function manifest(string $id, object $tenant): array
    {
        $path = $this->directory($id);
        $manifest = json_decode(file_get_contents($path.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        if ($manifest['format'] !== 1 || $manifest['id'] !== $id || $manifest['agency_id'] !== $tenant->agency_id
            || $manifest['tenant_id'] !== $tenant->id || ! in_array((int) $manifest['schema_version'], [1, 2, 3, 4, 5], true)
            || ! hash_equals($manifest['database_sha256'], hash_file('sha256', $path.'/database.dump'))
            || ! hash_equals($manifest['media_sha256'], hash_file('sha256', $path.'/media.tar'))) {
            throw new RuntimeException('Backup scope or checksum verification failed.');
        }

        return $manifest;
    }

    private function verifyMedia(string $path, array $manifest, string $rehearsal): void
    {
        mkdir($rehearsal, 0700, true);
        $archive = new PharData($path.'/media.tar');
        foreach ($manifest['files'] as $name => $file) {
            $expected = $file['disk'].'/'.$file['path'];
            if ($name !== $expected || ! isset($archive[$name]) || $archive[$name]->isLink()) {
                throw new RuntimeException('Media archive reference mismatch.');
            }
            $current = $this->file($file['disk'], $file['path'], $manifest['agency_id']);
            if (! hash_equals($file['sha256'], $current['sha256']) || ! hash_equals($file['sha256'], hash('sha256', $archive[$name]->getContent()))) {
                throw new RuntimeException('Media changed since backup; explicit recovery review required.');
            }
            $destination = $rehearsal.'/'.$name;
            if (! is_dir(dirname($destination))) {
                mkdir(dirname($destination), 0700, true);
            }
            file_put_contents($destination, $archive[$name]->getContent());
            chmod($destination, 0600);
            if (! hash_equals($file['sha256'], hash_file('sha256', $destination))) {
                throw new RuntimeException('Restored media checksum mismatch.');
            }
        }
    }

    private function journal(string $path, object $replacement, string $backup, string $state): void
    {
        $data = ['format' => 1, 'tenant_id' => $replacement->id, 'agency_id' => $replacement->agency_id,
            'database_name' => $replacement->database_name, 'secret_reference' => $replacement->secret_reference,
            'generation' => $replacement->generation, 'backup' => $backup, 'state' => $state, 'updated_at' => gmdate('c')];
        $temporary = $path.'.tmp';
        if (file_put_contents($temporary, json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Recovery journal unavailable.');
        }
        chmod($temporary, 0600);
        if (! rename($temporary, $path)) {
            throw new RuntimeException('Recovery journal could not be finalized.');
        }
    }

    /** @return array{database:string,activated:bool,generation:int} */
    public function restore(string $agency, string $backup, bool $activate = false, ?int $expectedGeneration = null): array
    {
        $tenant = $this->freeze($agency);
        $oldFenced = false;
        $activated = false;
        $journal = null;
        try {
            if ($activate && $expectedGeneration !== (int) $tenant->generation) {
                throw new RuntimeException('Recovery generation changed.');
            }
            $manifest = $this->manifest($backup, $tenant);
            $path = $this->directory($backup);
            $resource = (string) Str::uuid();
            $this->verifyMedia($path, $manifest, $path.'/rehearsals/'.$resource.'/media');
            abort_if($activate && (int) $manifest['schema_version'] !== config('tenancy.schema_version'), 409, 'Rehearse and upgrade an older backup before activation.');
            $replacement = clone $tenant;
            $replacement->schema_version = (int) $manifest['schema_version'];
            $replacement->resource_id = $resource;
            $replacement->database_name = 'pixera_tenant_'.str_replace('-', '', $resource);
            $replacement->secret_reference = (string) Str::uuid();
            $replacement->generation = (int) $tenant->generation + 1;
            $journal = $path.'/rehearsals/'.$resource.'/operation.json';
            $this->journal($journal, $replacement, $backup, 'reserved');
            $this->provisioning->createResources($replacement);
            $this->process([config('tenancy.tools.pg_restore'), '--exit-on-error', '--single-transaction', '--no-owner', '--no-privileges', '--dbname='.$replacement->database_name, $path.'/database.dump'], config('tenancy.provisioning.migrator_reference'), $replacement->database_name);
            $connection = $this->provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $replacement->database_name);
            if ($this->verification->fingerprints($connection) !== $manifest['fingerprints']) {
                throw new RuntimeException('Restored tenant rows differ from backup.');
            }
            $this->verification->centralReferences($connection, $agency);
            $update = $connection->prepare('UPDATE public.tenant_identity SET generation=? WHERE id=1 AND tenant_id=? AND agency_id=?');
            $update->execute([$replacement->generation, $tenant->id, $agency]);
            $this->verification->identity($connection, $replacement);
            $this->provisioning->grantAndVerify($connection, $replacement);
            if ($activate) {
                $current = $this->provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
                if ($this->verification->fingerprints($current) !== $manifest['fingerprints']) {
                    throw new RuntimeException('New business writes exist; automatic rollback is prohibited.');
                }
                $oldRole = $this->secrets->read($tenant->secret_reference)['username'];
                $current->exec('REVOKE INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA public FROM "'.$oldRole.'"');
                $current->exec('REVOKE CONNECT ON DATABASE "'.$tenant->database_name.'" FROM "'.$oldRole.'"');
                $oldFenced = true;
                $this->journal($journal, $replacement, $backup, 'old_runtime_fenced');
                $count = $this->central()->table('tenant_databases')->where('id', $tenant->id)->where('status', 'maintenance')->where('generation', $tenant->generation)->update([
                    'database_name' => $replacement->database_name, 'secret_reference' => $replacement->secret_reference, 'generation' => $replacement->generation,
                    'status' => 'ready', 'health' => 'verified', 'verified_at' => now(), 'updated_at' => now()]);
                if ($count !== 1) {
                    throw new RuntimeException('Recovery mapping changed.');
                }
                $activated = true;
            }
            $this->journal($journal, $replacement, $backup, $activated ? 'activated' : 'rehearsed');
            $report = ['database' => $replacement->database_name, 'activated' => $activated, 'generation' => $replacement->generation];
            file_put_contents($path.'/rehearsals/'.$resource.'/verification.json', json_encode($report, JSON_PRETTY_PRINT));

            return $report;
        } catch (\Throwable $error) {
            if ($journal !== null && isset($replacement)) {
                $this->journal($journal, $replacement, $backup, $oldFenced ? 'recovery_required' : 'failed');
            }
            throw $error;
        } finally {
            $this->release($tenant, $oldFenced && ! $activated ? 'failed' : 'ready');
        }
    }
}
