<?php

namespace App\Modules\Bookings\Repositories;

use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

final class Projects
{
    public function __construct(private ClientCatalog $clients, private AgencyWorkspace $workspace, private WorkforceDirectory $directory) {}

    public function query(MemberContext $actor): Builder
    {
        return DB::table('booking_projects')->where('agency_id', $actor->agencyReference);
    }

    public function clientName(MemberContext $actor, ?string $id): ?string
    {
        if (! $id || ! $this->workspace->allows($actor, 'clients.view')) {
            return null;
        }

        return $this->clients->names($actor, [$id])[$id] ?? null;
    }

    public function listing(MemberContext $actor, array $input): array
    {
        $query = $this->query($actor)->whereNull('archived_at');
        if (($input['search'] ?? '') !== '') {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $input['search']).'%';
            $query->where(fn ($query) => $query->where('title', 'like', $term)->orWhere('number', 'like', $term));
        }
        if (($input['status'] ?? 'all') !== 'all') {
            $query->where('status', $input['status']);
        }
        if (! empty($input['event_type'])) {
            $query->where('event_type', $input['event_type']);
        }

        foreach (['client_id', 'lead_id'] as $relationship) {
            if (! empty($input[$relationship])) {
                $query->where($relationship, $input[$relationship]);
            }
        }
        if (! empty($input['from'])) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('booking_events as e')->whereColumn('e.project_id', 'booking_projects.id')->whereColumn('e.agency_id', 'booking_projects.agency_id')->where('e.starts_at', '>=', CarbonImmutable::parse($input['from'], $this->directory->timezone($actor))->startOfDay()->utc()->toIso8601String()));
        }
        if (! empty($input['to'])) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('booking_events as e')->whereColumn('e.project_id', 'booking_projects.id')->whereColumn('e.agency_id', 'booking_projects.agency_id')->where('e.starts_at', '<=', CarbonImmutable::parse($input['to'], $this->directory->timezone($actor))->endOfDay()->utc()->toIso8601String()));
        }
        $columns = ['id', 'number', 'title', 'client_id', 'event_type', 'status', 'start_date', 'end_date', 'location', 'revision'];
        $financial = $this->workspace->allows($actor, 'projects.financial.view');
        if ($financial) {
            $columns[] = 'commercial_snapshot';
            $columns[] = 'currency';
        }
        $query->select($columns)->selectSub(DB::table('booking_events as e')->selectRaw('MIN(starts_at)')->whereColumn('e.project_id', 'booking_projects.id')->whereColumn('e.agency_id', 'booking_projects.agency_id')->whereIn('e.status', ['scheduled', 'in_progress'])->where('e.ends_at', '>', now('UTC')), 'next_shoot');
        foreach (['active_deliverables' => ['COUNT(*)', null], 'completed_deliverables' => ['COUNT(*)', ['completed', 'delivered']]] as $alias => [$expression,$statuses]) {
            $sub = DB::table('booking_deliverables as d')->selectRaw($expression)->whereColumn('d.project_id', 'booking_projects.id')->whereColumn('d.agency_id', 'booking_projects.agency_id')->whereNull('d.archived_at')->where('d.status', '!=', 'cancelled');
            if ($statuses) {
                $sub->whereIn('d.status', $statuses);
            }$query->selectSub($sub, $alias);
        }
        $query->selectSub(DB::table('booking_assignments as a')->join('booking_events as e', 'e.id', '=', 'a.event_id')->selectRaw('COUNT(*)')->whereColumn('e.project_id', 'booking_projects.id')->whereColumn('a.agency_id', 'booking_projects.agency_id')->whereNull('a.removed_at')->whereIn('e.status', ['scheduled', 'in_progress']), 'assigned_crew');
        foreach (['first_shoot' => 'MIN(starts_at)', 'last_shoot' => 'MAX(ends_at)'] as $alias => $expression) {
            $query->selectSub(DB::table('booking_events as e')->selectRaw($expression)->whereColumn('e.project_id', 'booking_projects.id')->whereColumn('e.agency_id', 'booking_projects.agency_id')->where('e.status', '!=', 'cancelled'), $alias);
        }
        $rows = ($input['sort'] ?? 'newest') === 'name' ? $query->orderBy('title') : $query->orderByDesc('created_at');
        $rows = $rows->orderBy('id')->paginate(20, ['*'], 'page', $input['page'] ?? 1);
        $names = $this->workspace->allows($actor, 'clients.view') ? $this->clients->names($actor, $rows->pluck('client_id')->filter()->all()) : [];
        $rows->through(function ($row) use ($names, $financial) {
            $row->client_name = $names[$row->client_id] ?? null;
            if ($financial) {
                $snapshot = $row->commercial_snapshot ? json_decode($row->commercial_snapshot, true) : null;
                $row->total_minor = $snapshot['totals']['total_minor'] ?? null;
                unset($row->commercial_snapshot);
            }

            return $row;
        });

        $result = $rows->toArray();
        $summary = $this->query($actor)->whereNull('archived_at')->selectRaw("COUNT(*) as total, SUM(CASE WHEN status IN ('confirmed','in_progress','post_production') THEN 1 ELSE 0 END) as active, SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")->first();
        $upcoming = DB::table('booking_events as e')->join('booking_projects as p', function ($join): void {
            $join->on('p.id', '=', 'e.project_id')->on('p.agency_id', '=', 'e.agency_id');
        })->where('e.agency_id', $actor->agencyReference)->whereNull('p.archived_at')->whereIn('p.status', ['confirmed', 'in_progress', 'post_production'])->where('e.status', 'scheduled')->where('e.starts_at', '>=', now('UTC')->toIso8601String())->count();
        $result['summary'] = ['total' => (int) $summary->total, 'active' => (int) $summary->active, 'in_progress' => (int) $summary->in_progress, 'completed' => (int) $summary->completed, 'upcoming_shoots' => $upcoming];

        return $result;
    }
}
