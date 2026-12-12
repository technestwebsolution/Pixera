<?php

namespace App\Modules\MediaAndGalleries\Support;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Explicit migration switch; an active tenant connection failure never falls back to shared persistence. */
final class MediaDatabase
{
    public static function tenantEnabled(): bool
    {
        return config('tenancy.enabled') && config('media.tenant_runtime_enabled');
    }

    public static function cacheKey(string $key): string
    {
        return self::tenantEnabled() ? app(TenantContext::class)->namespace('media:'.$key) : $key;
    }

    public static function tempDirectory(): string
    {
        $root = trim((string) config('media.storage.temp_directory', 'media-temp'), '/');

        return self::tenantEnabled() ? $root.'/'.app(TenantContext::class)->agency() : $root;
    }

    public static function transaction(\Closure $operation, int $attempts = 1): mixed
    {
        return self::tenantEnabled() ? TenantDatabase::transaction($operation) : DB::transaction($operation, $attempts);
    }

    public static function table(string $table): Builder
    {
        return self::tenantEnabled() ? TenantDatabase::table($table) : DB::table($table);
    }

    public static function connection(?string $name = null): Connection
    {
        if ($name !== null && $name !== 'tenant') {
            return DB::connection($name);
        }

        return self::tenantEnabled() ? TenantDatabase::connection() : DB::connection();
    }

    public static function afterCommit(callable $callback): void
    {
        self::connection()->afterCommit($callback);
    }

    public static function raw(string $expression): Expression
    {
        return self::connection()->raw($expression);
    }

    public static function getDriverName(): string
    {
        return self::connection()->getDriverName();
    }

    public static function __callStatic(string $method, array $arguments): mixed
    {
        return self::connection()->{$method}(...$arguments);
    }
}
