<?php

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

/** Console-only fan-out; each operation uses one verified database and releases its connection. */
final class MediaTenantOperations
{
    public function sum(Closure $operation, ?string $agency = null, bool $privacyCleanup = false): array
    {
        abort_unless(app()->runningInConsole(), 403);
        $tenants = DB::connection(config('tenancy.central_connection'))->table('tenant_databases as t')
            ->join('agencies as a', 'a.id', '=', 't.agency_id')->where('t.status', 'ready')
            ->where('t.schema_version', config('tenancy.schema_version'))
            ->when($agency !== null, fn ($query) => $query->where('t.agency_id', $agency))
            ->when(! $privacyCleanup, fn ($query) => $query->where('a.status', 'active'))
            ->select(['t.agency_id', 't.generation'])->orderBy('t.agency_id')->cursor();
        $context = app(TenantContext::class);
        $total = [];
        $failed = false;
        foreach ($tenants as $tenant) {
            try {
                $context->selectWorker($tenant->agency_id, (int) $tenant->generation, $privacyCleanup);
                $total = $this->add($total, $operation($tenant->agency_id));
            } catch (\Throwable $error) {
                $failed = true;
                logger()->error('Tenant media maintenance failed.', ['agency_id' => $tenant->agency_id, 'exception_type' => $error::class]);
            } finally {
                $context->clear();
            }
        }
        if ($failed) {
            throw new \RuntimeException('One or more studio media maintenance operations failed; inspect the scoped operational log.');
        }

        return $total;
    }

    private function add(array $total, array $summary): array
    {
        foreach ($summary as $key => $value) {
            $total[$key] = is_array($value) ? $this->add($total[$key] ?? [], $value) : ($total[$key] ?? 0) + $value;
        }

        return $total;
    }
}
