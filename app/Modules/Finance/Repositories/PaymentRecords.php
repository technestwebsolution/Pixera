<?php

namespace App\Modules\Finance\Repositories;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Database\Query\Builder;

final class PaymentRecords
{
    public function obligations(MemberContext $actor): Builder
    {
        return DB::table('finance_payment_obligations')->where('agency_id', $actor->agencyReference);
    }

    public function obligation(MemberContext $actor, string $event, bool $lock = false): object
    {
        if ($lock && DB::connection()->getDriverName() === 'pgsql') {
            $keys = array_values(unpack('N2', substr(hash('sha256', $actor->agencyReference.':'.$event, true), 0, 8)));
            DB::connection()->select('SELECT pg_advisory_xact_lock(?,?)', [$keys[0] & 0x7FFFFFFF, $keys[1] & 0x7FFFFFFF]);
        }

        return $this->obligations($actor)->where('event_id', $event)->firstOrFail();
    }

    public function payments(MemberContext $actor): Builder
    {
        return DB::table('finance_payments')->where('agency_id', $actor->agencyReference);
    }

    public function payment(MemberContext $actor, string $id): object
    {
        return $this->payments($actor)->where('id', $id)->firstOrFail();
    }

    public function received(MemberContext $actor, string $obligation, ?string $cutoff = null): int
    {
        return (int) $this->payments($actor)->where('obligation_id', $obligation)->when($cutoff, fn ($q) => $q->where('payment_date', '<=', $cutoff))->sum('signed_minor');
    }

    public function milestones(MemberContext $actor, string $obligation, ?string $cutoff = null): array
    {
        $paid = DB::table('finance_payment_allocations as a')->join('finance_payments as p', 'p.id', '=', 'a.payment_id')
            ->where('a.agency_id', $actor->agencyReference)->where('a.obligation_id', $obligation)
            ->when($cutoff, fn ($q) => $q->where('p.payment_date', '<=', $cutoff))
            ->selectRaw('a.milestone_id, SUM(a.amount_minor) as paid')->groupBy('a.milestone_id')->pluck('paid', 'milestone_id');

        return DB::table('finance_payment_milestones')->where('agency_id', $actor->agencyReference)->where('obligation_id', $obligation)->orderBy('position')->get()->map(function ($row) use ($paid): array {
            return (array) $row + ['received_minor' => (int) ($paid[$row->id] ?? 0), 'pending_minor' => (int) $row->amount_minor - (int) ($paid[$row->id] ?? 0)];
        })->all();
    }
}
