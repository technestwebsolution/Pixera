<?php

namespace App\Modules\Finance\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;

final class PaymentDueEvents
{
    public function __construct(private PaymentAccess $access, private PaymentReports $reports) {}

    public function refresh(MemberContext $actor): int
    {
        $this->access->authorize($actor);
        $today = $this->reports->today($actor);
        $last = '';
        $total = 0;
        do {
            $rows = $this->access->run($actor, 'payments.view', function () use ($actor, $today, $last): array {
                $paid = DB::table('finance_payment_allocations as a')->join('finance_payments as p', 'p.id', '=', 'a.payment_id')->where('a.agency_id', $actor->agencyReference)->where('p.payment_date', '<=', $today)->selectRaw('a.milestone_id,SUM(a.amount_minor) as received')->groupBy('a.milestone_id');
                $rows = DB::table('finance_payment_milestones as m')->leftJoinSub($paid, 'p', fn ($join) => $join->on('p.milestone_id', '=', 'm.id'))->where('m.agency_id', $actor->agencyReference)->whereNotNull('m.due_date')->where('m.due_date', '<=', $today)->whereRaw('m.amount_minor>COALESCE(p.received,0)')->when($last, fn ($q) => $q->where('m.id', '>', $last))->orderBy('m.id')->limit(200)->get(['m.id', 'm.obligation_id', 'm.due_date', DB::raw('m.amount_minor-COALESCE(p.received,0) AS pending_minor')]);
                foreach ($rows as $row) {
                    $this->access->outbox($actor->agencyReference, $row->due_date === $today ? 'payment.due' : 'payment.overdue', $row->id.':'.$row->due_date, ['milestone_id' => $row->id, 'obligation_id' => $row->obligation_id, 'due_date' => $row->due_date, 'unpaid_minor' => (int) $row->pending_minor, 'evaluated_on' => $today]);
                }

                return $rows->all();
            });
            $total += count($rows);
            $last = $rows ? end($rows)->id : $last;
        } while (count($rows) === 200);

        return $total;
    }
}
