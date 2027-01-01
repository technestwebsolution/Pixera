<?php

declare(strict_types=1);

namespace App\Modules\CRM\Repositories;

use App\Modules\CRM\Contracts\LeadReads;
use App\Modules\CRM\Services\LeadPermissions;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

final class LeadRepository implements LeadReads
{
    /** Keep historical records intact while grouping them with New before pagination. */
    private const PIPELINE_STAGE = "CASE WHEN l.stage = 'contacted' THEN 'new' ELSE l.stage END";

    public function __construct(private readonly LeadDirectory $directory) {}

    public function today(MemberContext $actor): string
    {
        return CarbonImmutable::now($this->directory->profile($actor)['timezone'] ?? 'UTC')->toDateString();
    }

    public function supportsFollowUpTime(): bool
    {
        return ! config('tenancy.enabled') || config('tenancy.schema_version') >= 6;
    }

    public function query(MemberContext $actor): Builder
    {
        return DB::table('crm_leads as l')->where('l.agency_id', $actor->agencyReference);
    }

    public function listing(MemberContext $actor, array $filters): Builder
    {
        $query = $this->query($actor)->leftJoin('crm_lead_follow_ups as f', function ($join): void {
            $join->on('f.lead_id', '=', 'l.id')->on('f.agency_id', '=', 'l.agency_id')->where('f.status', 'active');
        })->select([
            'l.id', 'l.name', 'l.phone', 'l.email', 'l.event_name', 'l.event_date', 'l.value_minor', 'l.currency',
            'l.source_id', 'l.source_name', 'l.assigned_membership_id', 'l.assigned_name', DB::raw(self::PIPELINE_STAGE.' as stage'),
            'l.archived_at', 'l.revision', 'l.created_at', 'l.updated_at',
            'f.due_date as follow_date', 'f.id as follow_id',
            ...($this->supportsFollowUpTime() ? ['f.due_time as follow_time'] : []),
        ]);
        if (config('clients.enabled')) {
            $query->addSelect('l.client_id');
        }
        $query->when(($filters['archived'] ?? false), fn ($q) => $q->whereNotNull('l.archived_at'), fn ($q) => $q->whereNull('l.archived_at'));
        if (! empty($filters['stage'])) {
            $query->whereIn('l.stage', $filters['stage'] === 'new' ? ['new', 'contacted'] : [$filters['stage']]);
        }
        foreach (['source_id', 'assigned_membership_id'] as $field) {
            $query->when($filters[$field] ?? null, fn ($q, $value) => $q->where('l.'.$field, $value));
        }
        $query->when($filters['mine'] ?? false, fn ($q) => $q->where('l.assigned_membership_id', $actor->membershipReference));
        $query->when($filters['search'] ?? null, function ($q, $value): void {
            $search = '%'.mb_strtolower($value).'%';
            $q->where(function ($group) use ($search): void {
                foreach (['name', 'phone', 'email', 'event_name'] as $field) {
                    $group->orWhereRaw('LOWER(l.'.$field.') LIKE ?', [$search]);
                }
            });
        });
        foreach (['event' => 'l.event_date', 'follow' => 'f.due_date'] as $prefix => $column) {
            $query->when($filters[$prefix.'_from'] ?? null, fn ($q, $date) => $q->where($column, '>=', $date));
            $query->when($filters[$prefix.'_to'] ?? null, fn ($q, $date) => $q->where($column, '<=', $date));
        }
        $status = $filters['follow_status'] ?? null;
        $today = $this->today($actor);
        if (in_array($status, ['today', 'upcoming', 'overdue'], true)) {
            $query->where('f.due_date', ['today' => '=', 'upcoming' => '>', 'overdue' => '<'][$status], $today);
        }
        if (in_array($status, ['completed', 'cancelled'], true)) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('crm_lead_follow_ups as history')
                ->whereColumn('history.lead_id', 'l.id')->whereColumn('history.agency_id', 'l.agency_id')->where('history.status', $status));
        }

        return $query;
    }

    public function clientOptions(MemberContext $actor, array $filters): array
    {
        $query = $this->query($actor)->whereNull('l.archived_at')->whereNull('l.client_id');
        if (isset($filters['lead_id'])) {
            $query->where('l.id', $filters['lead_id']);
        }
        if (isset($filters['search'])) {
            $search = '%'.mb_strtolower(trim($filters['search'])).'%';
            $query->where(function (Builder $group) use ($search): void {
                $group->whereRaw('LOWER(l.name) LIKE ?', [$search])
                    ->orWhere('l.phone', 'like', $search)
                    ->orWhereRaw('LOWER(l.email) LIKE ?', [$search]);
            });
        }

        $page = $query->orderByDesc('l.created_at')->orderBy('l.id')
            ->paginate(15, ['id', 'name', 'phone', 'email', 'notes', 'revision'], 'page', $filters['page'] ?? 1);

        return array_intersect_key($page->toArray(), array_flip(['data', 'total', 'current_page', 'last_page', 'per_page']));
    }

    public function rows(MemberContext $actor, array $filters): array
    {
        $sort = ['created_at' => 'l.created_at', 'event_date' => 'l.event_date', 'follow_date' => 'f.due_date', 'value_minor' => 'l.value_minor'][$filters['sort'] ?? 'created_at'];

        return $this->listing($actor, $filters)->when(($filters['sort'] ?? null) === 'value_minor', fn ($q) => $q->orderBy('l.currency'))->orderBy($sort, $filters['direction'] ?? 'desc')
            ->orderBy('l.id')->paginate(20)->toArray();
    }

    public function board(MemberContext $actor, array $filters): array
    {
        $sort = ['created_at' => 'l.created_at', 'event_date' => 'l.event_date', 'follow_date' => 'f.due_date', 'value_minor' => 'l.value_minor'][$filters['sort'] ?? 'created_at'];
        $direction = $filters['direction'] ?? 'desc';
        $query = $this->listing($actor, $filters);
        $counts = (clone $query)->select('l.currency')
            ->selectRaw(self::PIPELINE_STAGE.' as stage, COUNT(*) as total, SUM(l.value_minor) as total_minor')
            ->groupByRaw(self::PIPELINE_STAGE.', l.currency')->get()->groupBy('stage');
        $currencyOrder = ($filters['sort'] ?? null) === 'value_minor' ? 'l.currency, ' : '';
        $ranked = $query->selectRaw('ROW_NUMBER() OVER (PARTITION BY '.self::PIPELINE_STAGE." ORDER BY {$currencyOrder}{$sort} {$direction}, l.id) as row_number");
        $page = (int) ($filters['page'] ?? 1);
        $rows = DB::query()->fromSub($ranked, 'ranked')->whereBetween('row_number', [($page - 1) * 20 + 1, $page * 20])
            ->orderBy('row_number')->get()->groupBy('stage');
        $stages = isset($filters['stage']) ? [$filters['stage']] : LeadPermissions::STAGES;
        $columns = [];
        foreach ($stages as $stage) {
            $groups = $counts->get($stage, collect());
            $total = (int) $groups->sum('total');
            $columns[$stage] = ['data' => $rows->get($stage, collect())->all(), 'total' => $total,
                'values' => $groups->filter(fn ($row) => $row->total_minor !== null)->map(fn ($row) => ['currency' => $row->currency, 'total_minor' => $row->total_minor])->values()->all(),
                'current_page' => $page, 'last_page' => max(1, (int) ceil($total / 20)), 'per_page' => 20];
        }

        return $columns;
    }

    public function duplicates(MemberContext $actor, array $filters): array
    {
        if (empty($filters['phone']) && empty($filters['email'])) {
            return [];
        }

        return $this->query($actor)->where(function ($query) use ($filters): void {
            $query->when($filters['phone'] ?? null, fn ($q, $value) => $q->orWhere('phone', $value))
                ->when($filters['email'] ?? null, fn ($q, $value) => $q->orWhere('email', $value));
        })->orderByDesc('created_at')->orderBy('id')->limit(5)->get(['id', 'name', 'event_name'])->map(fn ($row) => (array) $row)->all();
    }

    public function summary(MemberContext $actor): array
    {
        $today = $this->today($actor);
        $profile = $this->directory->profile($actor);
        $from = CarbonImmutable::parse($today, $profile['timezone'] ?? 'UTC')->startOfMonth()->utc();
        $to = $from->setTimezone($profile['timezone'] ?? 'UTC')->addMonth()->utc();
        $base = $this->query($actor)->whereNull('l.archived_at');

        return [
            'today' => $today, 'currency' => $profile['currency'],
            'open_count' => (clone $base)->whereIn('stage', LeadPermissions::OPEN)->count(),
            'pipeline' => (clone $base)->whereIn('stage', LeadPermissions::OPEN)->whereNotNull('value_minor')
                ->groupBy('currency')->selectRaw('currency, SUM(value_minor) as total_minor')->get(),
            'due_today' => (clone $base)->whereIn('stage', LeadPermissions::OPEN)
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('crm_lead_follow_ups as f')->whereColumn('f.lead_id', 'l.id')
                    ->whereColumn('f.agency_id', 'l.agency_id')->where('f.status', 'active')->where('f.due_date', $today))->count(),
            'won_month' => (clone $base)->where('stage', 'won')->where('outcome_at', '>=', $from)->where('outcome_at', '<', $to)->count(),
            'stages' => (clone $base)->groupByRaw(self::PIPELINE_STAGE.', l.currency')
                ->selectRaw(self::PIPELINE_STAGE.' as stage, l.currency, COUNT(*) as count, SUM(l.value_minor) as total_minor')->get(),
        ];
    }

    public function details(MemberContext $actor, string $id): array
    {
        $lead = (clone $this->listing($actor, ['archived' => $this->query($actor)->where('id', $id)->whereNotNull('archived_at')->exists()]))
            ->where('l.id', $id)->addSelect('l.notes', 'l.outcome_reason')->first();
        abort_unless($lead !== null, 404);

        return ['lead' => $lead,
            'activities' => DB::table('crm_lead_activities')->where('agency_id', $actor->agencyReference)->where('lead_id', $id)
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(25, ['id', 'actor_name', 'event', 'message', 'created_at'])->toArray(),
            'follow_ups' => DB::table('crm_lead_follow_ups')->where('agency_id', $actor->agencyReference)->where('lead_id', $id)
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(25, [
                    'id', 'due_date', ...($this->supportsFollowUpTime() ? ['due_time'] : []),
                    'status', 'completion_note', 'created_at', 'finished_at',
                ], 'follow_page')->toArray()];
    }

    public function followUps(MemberContext $actor, array $filters): array
    {
        $query = $this->query($actor)->whereNull('l.archived_at')->join('crm_lead_follow_ups as f', function ($join): void {
            $join->on('f.lead_id', '=', 'l.id')->on('f.agency_id', '=', 'l.agency_id');
        });
        $status = $filters['follow_status'] ?? 'today';
        if (in_array($status, ['completed', 'cancelled'], true)) {
            $query->where('f.status', $status);
        } else {
            $query->where('f.status', 'active')->where('f.due_date', ['today' => '=', 'upcoming' => '>', 'overdue' => '<'][$status], $this->today($actor));
        }

        return $query->orderBy('f.due_date')->orderBy('f.id')->paginate(20, [
            'l.id', 'l.name', DB::raw(self::PIPELINE_STAGE.' as stage'), 'l.revision', 'f.id as follow_id', 'f.due_date as follow_date',
            ...($this->supportsFollowUpTime() ? ['f.due_time as follow_time'] : []),
            'f.status', 'f.completion_note',
        ])->toArray();
    }
}
