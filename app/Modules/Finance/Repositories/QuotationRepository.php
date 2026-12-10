<?php

namespace App\Modules\Finance\Repositories;

use App\Modules\Finance\Contracts\QuotationReads;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

final class QuotationRepository implements QuotationReads
{
    public function __construct(private LeadDirectory $agency) {}

    public function today(MemberContext $actor): string
    {
        return CarbonImmutable::now($this->agency->profile($actor)['timezone'] ?? 'UTC')->toDateString();
    }

    public function query(MemberContext $actor): Builder
    {
        return DB::table('finance_quotations')->where('agency_id', $actor->agencyReference);
    }

    public function find(MemberContext $actor, string $id): object
    {
        return $this->query($actor)->where('id', $id)->firstOrFail();
    }

    public function decode(object $row): array
    {
        $data = array_intersect_key((array) $row, array_flip(['id', 'number', 'title', 'client_name', 'currency', 'status', 'event_date', 'valid_until', 'revision', 'issued_version', 'archived_at', 'client_id', 'lead_id', 'created_at', 'updated_at', 'total_minor']));
        $data['definition'] = json_decode($row->definition, true);
        $data['totals'] = json_decode($row->totals, true);

        return $data;
    }

    private function filtered(MemberContext $actor, array $f): Builder
    {
        $today = $this->today($actor);
        $q = $this->query($actor)->when(! empty($f['archived']), fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'));
        $status = $f['status'] ?? 'all';
        if ($status === 'expired') {
            $q->where('status', 'sent')->where('valid_until', '<', $today);
        } elseif ($status !== 'all') {
            $q->where('status', $status);
            if ($status === 'sent') {
                $q->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today));
            }
        }
        foreach (['client_id', 'lead_id'] as $field) {
            if (! empty($f[$field])) {
                $q->where($field, $f[$field]);
            }
        }
        if (! empty($f['date_from'])) {
            $q->whereDate('created_at', '>=', $f['date_from']);
        }if (! empty($f['date_to'])) {
            $q->whereDate('created_at', '<=', $f['date_to']);
        }
        if (! empty($f['search'])) {
            $term = '%'.mb_strtolower(str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['search'])).'%';
            $q->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(number) LIKE ?', [$term])->orWhereRaw('LOWER(title) LIKE ?', [$term]);
                $q->orWhereRaw('LOWER(contact_search) LIKE ?', [$term]);
            });
        }

        return $q;
    }

    public function listing(MemberContext $actor, array $filters): array
    {
        $today = $this->today($actor);
        $q = $this->filtered($actor, $filters);
        $sort = $filters['sort'] ?? 'newest';
        $q->orderBy($sort === 'number' ? 'number' : 'created_at', $sort === 'oldest' ? 'asc' : 'desc')->orderBy('id');
        $p = $q->paginate(20, ['id', 'number', 'title', 'client_name', 'currency', 'status', 'event_date', 'valid_until', 'revision', 'issued_version', 'archived_at', 'client_id', 'lead_id', 'created_at', 'updated_at', 'total_minor'], 'page', $filters['page'] ?? 1)->toArray();
        $p['data'] = array_map(function ($r) use ($today) {
            $a = (array) $r;
            $a['effective_status'] = $r->status === 'sent' && $r->valid_until && $r->valid_until < $today ? 'expired' : $r->status;

            return $a;
        }, $p['data']);

        return array_intersect_key($p, array_flip(['data', 'total', 'current_page', 'last_page', 'per_page']));
    }

    public function summary(MemberContext $actor): array
    {
        $today = $this->today($actor);
        $base = $this->query($actor)->whereNull('archived_at');

        return ['counts' => (clone $base)->selectRaw('status, COUNT(*) as count')->groupBy('status')->get(), 'expired_count' => (clone $base)->where('status', 'sent')->where('valid_until', '<', $today)->count(), 'open' => (clone $base)->whereIn('status', ['draft', 'sent'])->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->selectRaw('currency,COUNT(*) as count,SUM(total_minor) as total_minor')->groupBy('currency')->get()];
    }

    public function detail(MemberContext $actor, string $id): array
    {
        $data = $this->decode($this->find($actor, $id));
        $today = $this->today($actor);
        $data['effective_status'] = $data['status'] === 'sent' && $data['valid_until'] && $data['valid_until'] < $today ? 'expired' : $data['status'];
        $data['activities'] = DB::table('finance_quote_events')->where('agency_id', $actor->agencyReference)->where('target_id', $id)->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get(['id', 'actor_name', 'event', 'changes', 'created_at'])->all();
        $data['revisions'] = DB::table('finance_quote_revisions')->where('agency_id', $actor->agencyReference)->where('quotation_id', $id)->orderByDesc('version')->limit(100)->get(['version', 'issued_at', 'document_id'])->all();

        return $data;
    }
}
