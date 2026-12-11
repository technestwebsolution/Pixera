<?php

namespace App\Modules\Finance\Repositories;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Database\Query\Builder;

final class CashBookRecords
{
    public function expenses(MemberContext $actor): Builder
    {
        return DB::table('finance_expenses')->where('agency_id', $actor->agencyReference);
    }

    public function expense(MemberContext $actor, string $id): object
    {
        return $this->expenses($actor)->where('id', $id)->firstOrFail();
    }

    public function movements(MemberContext $actor): Builder
    {
        $expenses = DB::table('finance_expenses as e')->leftJoin('finance_expense_documents as d', fn ($j) => $j->on('d.expense_id', '=', 'e.id')->on('d.agency_id', '=', 'e.agency_id'))->leftJoin('finance_expenses as r', fn ($j) => $j->on('r.original_id', '=', 'e.id')->on('r.agency_id', '=', 'e.agency_id'))->where('e.agency_id', $actor->agencyReference)
            ->selectRaw("e.id, e.expense_date as movement_date, e.kind, e.signed_minor, e.currency, e.method, e.category, e.payee as description, e.event_id, e.created_at, 'expense' as source, CASE WHEN d.id IS NULL THEN 0 ELSE 1 END as has_document, CASE WHEN r.id IS NULL THEN 0 ELSE 1 END as reversed");
        $payments = DB::table('finance_payments as p')->join('finance_payment_obligations as o', fn ($j) => $j->on('o.id', '=', 'p.obligation_id')->on('o.agency_id', '=', 'p.agency_id'))
            ->where('p.agency_id', $actor->agencyReference)->selectRaw("p.id, p.payment_date as movement_date, p.kind, p.signed_minor, p.currency, p.method, 'client_payment' as category, o.client_name as description, o.event_id, p.created_at, 'payment' as source, 0 as has_document, 0 as reversed");

        return DB::query()->fromSub($expenses->unionAll($payments), 'movements');
    }
}
