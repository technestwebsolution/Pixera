<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class TenantDatabase
{
    public static function connection(): Connection
    {
        return config('tenancy.enabled') ? app(TenantContext::class)->connection() : DB::connection();
    }

    public static function table(string $table): Builder
    {
        if (! config('tenancy.enabled')) {
            return DB::table($table);
        }
        if ($table === 'identity_audit_events') {
            $table = 'tenant_business_audit_events';
        }
        $owner = TableOwnership::owner($table);
        abort_if($owner === 'mixed', 503, 'Mixed historical audit access requires an explicit boundary.');

        return ($owner === 'central' ? DB::connection(config('tenancy.central_connection')) : self::connection())->table($table);
    }

    public static function transaction(Closure $operation): mixed
    {
        if (! config('tenancy.enabled')) {
            return DB::transaction($operation);
        }
        $tenant = self::connection();

        $central = DB::connection(config('tenancy.central_connection'));
        $result = $central->transaction(function () use ($central, $tenant, $operation): mixed {
            $context = app(TenantContext::class);
            $central->table('agencies')->where('id', $context->agency())->lockForUpdate()->firstOrFail();
            $context->assertReady();
            if (! $context->hasServiceScope() && request()->is('api/*') && ! request()->isMethod('GET')) {
                abort_unless(request()->header('X-Pixera-Tenant-Generation') === (string) $context->generation(), 409, 'Refresh this studio before saving.');
            }

            return $tenant->transaction($operation);
        });
        if ($central->transactionLevel() === 0 && $tenant->transactionLevel() === 0) {
            try {
                app(TenantBusinessAudit::class)->publish($tenant->getPdo(), app(TenantContext::class)->agency());
            } catch (\Throwable) {
                // Publication retries from the committed tenant outbox; business evidence is durable.
            }
        }

        return $result;
    }

    public static function raw(string $expression): Expression
    {
        return DB::raw($expression);
    }

    public static function query(): Builder
    {
        return self::connection()->query();
    }

    public static function transactionLevel(): int
    {
        return self::connection()->transactionLevel();
    }

    public static function afterRollBack(callable $callback): void
    {
        self::connection()->afterRollBack($callback);
    }
}
