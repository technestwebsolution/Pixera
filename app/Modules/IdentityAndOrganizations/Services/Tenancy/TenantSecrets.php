<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;

final class TenantSecrets
{
    private function path(string $reference, bool $operational = false): string
    {
        if (! Str::isUuid($reference)) {
            throw new RuntimeException('Invalid tenant secret reference.');
        }

        $root = $operational ? (config('tenancy.operational_secret_root') ?: config('tenancy.secret_root')) : config('tenancy.secret_root');
        if ($operational && config('tenancy.shared_runtime_vault')
            && (! config('tenancy.operational_secret_root') || $root === config('tenancy.secret_root'))) {
            throw new RuntimeException('Separate operational secret storage is required.');
        }

        return $root.'/'.$reference.'.enc';
    }

    /** @return array{username:string,password:string,database:string} */
    public function read(string $reference): array
    {
        return $this->readFile($this->path($reference), (bool) config('tenancy.shared_runtime_vault'));
    }

    /** @return array{username:string,password:string,database:string} */
    public function readOperational(string $reference): array
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);

        return $this->readFile($this->path($reference, operational: true), false);
    }

    /** @return array{username:string,password:string,database:string} */
    private function readFile(string $path, bool $shared): array
    {
        if (! is_file($path) || ! ($shared ? $this->isRuntimeVault($path) : TenantPrivateFiles::isPrivate($path, checkParent: true))) {
            throw new RuntimeException('Tenant secret is unavailable or has unsafe permissions.');
        }
        try {
            $value = json_decode(Crypt::decryptString(file_get_contents($path)), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new RuntimeException('Tenant secret could not be resolved.');
        }
        if (! is_array($value) || array_keys($value) !== ['username', 'password', 'database']
            || ! is_string($value['username']) || ! is_string($value['password']) || ! is_string($value['database'])) {
            throw new RuntimeException('Tenant secret has an invalid structure.');
        }

        return $value;
    }

    /** @param array{username:string,password:string,database:string} $value */
    public function create(string $reference, #[\SensitiveParameter] array $value): void
    {
        $this->writeFile($this->path($reference), $value, (bool) config('tenancy.shared_runtime_vault'));
    }

    /** @param array{username:string,password:string,database:string} $value */
    public function createOperational(string $reference, #[\SensitiveParameter] array $value): void
    {
        abort_unless(app()->runningInConsole() && config('tenancy.provisioning.enabled'), 403);
        $this->writeFile($this->path($reference, operational: true), $value, false);
    }

    private function isRuntimeVault(string $path): bool
    {
        if (PHP_OS_FAMILY !== 'Linux' || is_link($path) || is_link(dirname($path))) {
            return false;
        }
        $file = @stat($path);
        $root = @stat(dirname($path));

        return $file !== false && $root !== false
            && ($root['mode'] & 07777) === 02750 && $root['uid'] === 120 && $root['gid'] === 988
            && ($file['mode'] & 07777) === 0640 && $file['uid'] === 120 && $file['gid'] === 988;
    }

    /** @param array{username:string,password:string,database:string} $value */
    private function writeFile(string $path, #[\SensitiveParameter] array $value, bool $shared): void
    {
        $root = dirname($path);
        if (! $shared && ! is_dir($root) && ! mkdir($root, 0700, true)) {
            throw new RuntimeException('Tenant secret storage is unavailable.');
        }
        if ($shared ? ! $this->isRuntimeVaultDirectory($root) : ! TenantPrivateFiles::isPrivate($root)) {
            throw new RuntimeException('Tenant secret root has unsafe permissions.');
        }
        $handle = fopen($path, 'x');
        if ($handle === false) {
            throw new RuntimeException('Tenant secret reference already exists.');
        }
        try {
            if (PHP_OS_FAMILY !== 'Windows') {
                chmod($path, $shared ? 0640 : 0600);
            }
            if ($shared ? ! $this->isRuntimeVault($path) : ! TenantPrivateFiles::isPrivate($path)) {
                throw new RuntimeException('Tenant secret file has unsafe permissions.');
            }
            $encrypted = Crypt::encryptString(json_encode($value, JSON_THROW_ON_ERROR));
            if (fwrite($handle, $encrypted) !== strlen($encrypted)) {
                throw new RuntimeException('Tenant secret could not be persisted.');
            }
        } finally {
            fclose($handle);
        }
    }

    private function isRuntimeVaultDirectory(string $path): bool
    {
        if (PHP_OS_FAMILY !== 'Linux' || is_link($path)) {
            return false;
        }
        $root = @stat($path);

        return $root !== false && ($root['mode'] & 07777) === 02750
            && $root['uid'] === 120 && $root['gid'] === 988;
    }
}
