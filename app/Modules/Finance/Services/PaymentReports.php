<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Repositories\PaymentRecords;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

final class PaymentReports
{
    public function __construct(private PaymentAccess $access, private PaymentRecords $records, private WorkforceDirectory $directory) {}

    public function today(MemberContext $actor): string
    {
        return CarbonImmutable::now($this->directory->timezone($actor))->toDateString();
    }

    public function accounts(MemberContext $actor, array $input): Builder
    {
        $today = $this->today($actor);
        $cutoff = $input['cutoff'] ?? $today;
        if ($cutoff > $today) {
            throw ValidationException::withMessages(['cutoff' => 'Choose today or an earlier date to see actual balances.']);
        }
        $payments = DB::table('finance_payments')->where('agency_id', $actor->agencyReference)->where('payment_date', '<=', $cutoff)->selectRaw('obligation_id,SUM(signed_minor) as received')->groupBy('obligation_id');
        $allocations = DB::table('finance_payment_allocations as a')->join('finance_payments as p', 'p.id', '=', 'a.payment_id')->where('a.agency_id', $actor->agencyReference)->where('p.payment_date', '<=', $cutoff)->selectRaw('a.milestone_id,SUM(a.amount_minor) as received')->groupBy('a.milestone_id');
        $due = DB::table('finance_payment_milestones as m')->leftJoinSub($allocations, 'a', fn ($j) => $j->on('a.milestone_id', '=', 'm.id'))->where('m.agency_id', $actor->agencyReference)
            ->selectRaw('m.obligation_id,SUM(CASE WHEN m.due_date < ? THEN m.amount_minor-COALESCE(a.received,0) ELSE 0 END) as overdue,MIN(CASE WHEN m.amount_minor>COALESCE(a.received,0) THEN m.due_date ELSE NULL END) as next_due', [$cutoff])->groupBy('m.obligation_id');
        $end = CarbonImmutable::parse($cutoff, $this->directory->timezone($actor))->addDay()->startOfDay()->utc()->toDateTimeString();
        $q = DB::table('finance_payment_obligations as o')->leftJoinSub($payments, 'p', fn ($j) => $j->on('p.obligation_id', '=', 'o.id'))->leftJoinSub($due, 'd', fn ($j) => $j->on('d.obligation_id', '=', 'o.id'))->where('o.agency_id', $actor->agencyReference)->where('o.committed_at', '<', $end);
        foreach (['client_id' => 'o.client_id', 'event_id' => 'o.event_id', 'currency' => 'o.currency'] as $key => $column) {
            if (! empty($input[$key])) {
                $q->where($column, $input[$key]);
            }
        }
        if (! empty($input['search'])) {
            $term = '%'.addcslashes($input['search'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('o.event_title', 'like', $term)->orWhere('o.client_name', 'like', $term)->orWhere('o.event_number', 'like', $term));
        }

        return $q;
    }

    public function listing(MemberContext $actor, array $input): array
    {
        $this->access->authorize($actor);
        if (($input['section'] ?? '') === 'receipts') {
            $this->access->authorize($actor, 'payments.receipts');
        }
        $section = $input['section'] ?? 'overview';
        $q = $this->accounts($actor, $input);
        if (in_array($section, ['pending', 'overdue'], true)) {
            $q->whereRaw('o.amount_minor>COALESCE(p.received,0)');
        }
        if ($section === 'overdue') {
            $q->whereRaw('COALESCE(d.overdue,0)>0');
        }
        $status = $input['status'] ?? null;
        if ($status === 'unpaid') {
            $q->whereRaw('COALESCE(p.received,0)=0 AND o.amount_minor>0');
        }
        if ($status === 'partially_paid') {
            $q->whereRaw('COALESCE(p.received,0)>0 AND COALESCE(p.received,0)<o.amount_minor');
        }
        if ($status === 'fully_paid') {
            $q->whereRaw('COALESCE(p.received,0)=o.amount_minor');
        }
        $totals = (clone $q)->selectRaw('o.currency,SUM(o.amount_minor) as booking_minor,SUM(COALESCE(p.received,0)) as received_minor,SUM(o.amount_minor-COALESCE(p.received,0)) as pending_minor,SUM(COALESCE(d.overdue,0)) as overdue_minor')->groupBy('o.currency')->orderBy('o.currency')->get()->all();
        $rows = in_array($section, ['all', 'receipts'], true) ? $this->history($actor, $input, $section) : $q->selectRaw('o.id,o.event_id,o.client_id,o.currency,o.amount_minor as total_minor,o.event_title,o.event_number,o.event_date,o.client_name,COALESCE(p.received,0) as received_minor,o.amount_minor-COALESCE(p.received,0) as pending_minor,COALESCE(d.overdue,0) as overdue_minor,d.next_due')->orderBy('d.next_due')->orderBy('o.id')->paginate(20, ['*'], 'page', $input['page'] ?? 1)->toArray();

        return ['summary' => $totals, 'cutoff' => $input['cutoff'] ?? $this->today($actor), 'records' => $rows];
    }

    public function history(MemberContext $actor, array $input, string $section): array
    {
        $q = DB::table('finance_payments as p')->join('finance_payment_obligations as o', function ($j) {
            $j->on('o.id', '=', 'p.obligation_id')->on('o.agency_id', '=', 'p.agency_id');
        })->leftJoin('finance_payment_receipts as r', 'r.payment_id', '=', 'p.id')->leftJoin('finance_payment_documents as proof', fn ($join) => $join->on('proof.payment_id', '=', 'p.id')->where('proof.kind', 'proof'))->where('p.agency_id', $actor->agencyReference);
        if ($section === 'receipts') {
            $q->whereNotNull('r.id');
        }
        foreach (['client_id' => 'o.client_id', 'event_id' => 'o.event_id', 'currency' => 'p.currency', 'method' => 'p.method', 'kind' => 'p.kind'] as $key => $column) {
            if (! empty($input[$key])) {
                $q->where($column, $input[$key]);
            }
        }
        if (! empty($input['from'])) {
            $q->where('p.payment_date', '>=', $input['from']);
        }
        if (! empty($input['to'])) {
            $q->where('p.payment_date', '<=', $input['to']);
        }
        $q->where('p.payment_date', '<=', $input['cutoff'] ?? $this->today($actor));
        if (! empty($input['search'])) {
            $term = '%'.addcslashes($input['search'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('o.event_title', 'like', $term)->orWhere('o.client_name', 'like', $term)->orWhere('p.transaction_reference', 'like', $term)->orWhere('r.number', 'like', $term));
        }

        if (! empty($input['status'])) {
            $accounts = $this->accounts($actor, array_diff_key($input, ['search' => true]));
            $status = $input['status'];
            if ($status === 'unpaid') {
                $accounts->whereRaw('COALESCE(p.received,0)=0 AND o.amount_minor>0');
            }
            if ($status === 'partially_paid') {
                $accounts->whereRaw('COALESCE(p.received,0)>0 AND COALESCE(p.received,0)<o.amount_minor');
            }
            if ($status === 'fully_paid') {
                $accounts->whereRaw('COALESCE(p.received,0)=o.amount_minor');
            }
            $q->whereIn('o.id', $accounts->select('o.id'));
        }

        return $q->orderByDesc('p.payment_date')->orderByDesc('p.created_at')->orderByDesc('p.id')->paginate(20, ['p.id', 'p.kind', 'p.original_id', 'p.amount_minor', 'p.signed_minor', 'p.currency', 'p.payment_date', 'p.method', 'p.transaction_reference', 'p.notes', 'p.reason', 'o.event_id', 'o.event_title', 'o.client_id', 'o.client_name', 'r.id as receipt_id', 'r.number as receipt_number', 'proof.id as proof_id'], 'page', $input['page'] ?? 1)->toArray();
    }

    public function dashboard(MemberContext $actor, string $period): array
    {
        $this->access->authorize($actor);
        $now = CarbonImmutable::now($this->directory->timezone($actor));
        $start = match ($period) {
            'Weekly' => $now->startOfWeek(),'Yearly' => $now->startOfYear(),default => $now->startOfMonth()
        };
        $collections = $this->records->payments($actor)->whereBetween('payment_date', [$start->toDateString(), $now->toDateString()])->selectRaw('currency,SUM(signed_minor) as collected_minor')->groupBy('currency')->get();
        $pending = $this->accounts($actor, ['cutoff' => $now->toDateString()])->selectRaw('o.currency,SUM(o.amount_minor-COALESCE(p.received,0)) as pending_minor')->groupBy('o.currency')->get();
        $currencies = $collections->pluck('currency')->merge($pending->pluck('currency'))->unique()->sort()->values();

        return ['from' => $start->toDateString(), 'cutoff' => $now->toDateString(), 'currencies' => $currencies->map(fn ($currency) => ['currency' => $currency, 'collected_minor' => (int) ($collections->firstWhere('currency', $currency)->collected_minor ?? 0), 'pending_minor' => (int) ($pending->firstWhere('currency', $currency)->pending_minor ?? 0)])->all()];
    }
}
