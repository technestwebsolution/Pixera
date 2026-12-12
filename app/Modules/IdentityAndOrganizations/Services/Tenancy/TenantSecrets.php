<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;

final class TenantSecrets
{
    private function path(string $reference): string
    {
        if (! Str::isUuid($reference)) {
            throw new RuntimeException('Invalid tenant secret reference.');
        }

        return config('tenancy.secret_root').'/'.$reference.'.enc';
    }

    /** @return array{username:string,password:string,database:string} */
    public function read(string $reference): array
    {
        $path = $this->path($reference);
        if (! is_file($path) || ! TenantPrivateFiles::isPrivate($path, checkParent: true)) {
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
        $path = $this->path($reference);
        $root = dirname($path);
        if (! is_dir($root) && ! mkdir($root, 0700, true)) {
            throw new RuntimeException('Tenant secret storage is unavailable.');
        }
        if (! TenantPrivateFiles::isPrivate($root)) {
            throw new RuntimeException('Tenant secret root has unsafe permissions.');
        }
        $handle = fopen($path, 'x');
        if ($handle === false) {
            throw new RuntimeException('Tenant secret reference already exists.');
        }
        try {
            if (PHP_OS_FAMILY !== 'Windows') {
                chmod($path, 0600);
            }
            if (! TenantPrivateFiles::isPrivate($path)) {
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
}
