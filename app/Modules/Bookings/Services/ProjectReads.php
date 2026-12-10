<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Repositories\Projects;
use App\Modules\Finance\Contracts\PaymentAccounts;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Carbon\CarbonImmutable;

final class ProjectReads
{
    public function __construct(private Projects $projects, private BookingAccess $access, private ProjectLifecycle $lifecycle, private WorkforceDirectory $directory) {}

    public function section(MemberContext $actor, string $id, string $section, int $page = 1): array
    {
        $this->access->authorize($actor);
        $project = $this->projects->query($actor)->where('id', $id)->firstOrFail();
        if ($section === 'overview') {
            $row = (array) $project;
            $dates = DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->where('status', '!=', 'cancelled')->selectRaw('MIN(starts_at) as first, MAX(ends_at) as last')->first();
            $zone = $this->directory->timezone($actor);
            $row['start_date'] = $dates->first ? CarbonImmutable::parse($dates->first)->setTimezone($zone)->toDateString() : null;
            $row['end_date'] = $dates->last ? CarbonImmutable::parse($dates->last)->subMicrosecond()->setTimezone($zone)->toDateString() : null;
            $row['client_name'] = $this->projects->clientName($actor, $project->client_id);
            unset($row['request_key'], $row['request_hash'], $row['agency_id'], $row['created_by'], $row['commercial_snapshot'], $row['agreed_value'], $row['currency'], $row['internal_notes']);

            return ['project' => $row, 'review' => $this->lifecycle->review($actor, $id)];
        }
        if ($section === 'payments') {
            if (config('payments.enabled')) {
                return app(PaymentAccounts::class)->event($actor, $id);
            }
            $this->access->authorize($actor, 'projects.financial.view');

            return ['snapshot' => $project->commercial_snapshot ? json_decode($project->commercial_snapshot, true) : null, 'tracking_available' => false, 'received' => null, 'outstanding' => null];
        }
        if ($section === 'activity') {
            return DB::table('identity_audit_events')->where('agency_id', $actor->agencyReference)->where('target_type', 'booking_project')->where('target_reference', $id)->orderByDesc('created_at')->orderBy('id')->paginate(25, ['id', 'event', 'actor_user_id', 'created_at', 'changes'], 'page', $page)->toArray();
        }
        if ($section === 'crew') {
            $shoots = DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->orderBy('starts_at')->get(['id', 'title', 'revision', 'status', 'starts_at', 'ends_at']);
            $requirements = DB::table('booking_requirements')->where('agency_id', $actor->agencyReference)->whereIn('event_id', $shoots->pluck('id'))->get(['id', 'event_id', 'role', 'quantity']);
            $assignments = DB::table('booking_assignments')->where('agency_id', $actor->agencyReference)->whereIn('event_id', $shoots->pluck('id'))->whereNull('removed_at')->get(['id', 'event_id', 'membership_id', 'role']);

            $names = $this->directory->people($actor)->whereIn('members.id', $assignments->pluck('membership_id'))->pluck('people.name', 'members.id');
            $assignments->transform(function ($assignment) use ($names) {
                $assignment->name = $names[$assignment->membership_id] ?? 'Studio member';

                return $assignment;
            });

            return ['shoots' => $shoots, 'requirements' => $requirements, 'assignments' => $assignments];
        }
        $table = match ($section) {
            'shoots' => 'events', 'deliverables' => 'deliverables', 'notes' => 'notes', 'documents' => 'documents', default => abort(404)
        };
        if ($section === 'notes' || $section === 'documents') {
            $this->access->authorize($actor, 'projects.'.$section.'.manage');
        }
        $columns = match ($section) {
            'shoots' => ['id', 'title', 'event_type', 'status', 'starts_at', 'ends_at', 'timezone', 'venue', 'address', 'instructions', 'revision'],
            'deliverables' => ['id', 'title', 'type', 'event_id', 'responsible_id', 'due_date', 'status', 'description', 'notes', 'completed_at', 'revision', 'archived_at'],
            'notes' => ['id', 'author_id', 'content', 'created_at', 'updated_at', 'revision', 'archived_at'],
            'documents' => ['id', 'label', 'mime', 'bytes', 'revision', 'archived_at', 'created_at'],
        };

        $rows = DB::table('booking_'.$table)->where('agency_id', $actor->agencyReference)->where('project_id', $id)->orderBy('id')->paginate(25, $columns, 'page', $page);
        if ($section === 'shoots') {
            $requirements = DB::table('booking_requirements')->where('agency_id', $actor->agencyReference)->whereIn('event_id', $rows->pluck('id'))->get(['event_id', 'role', 'quantity', 'instructions'])->groupBy('event_id');
            $rows->through(function ($row) use ($requirements) {
                $row->requirements = $requirements->get($row->id, collect())->map(fn ($r) => ['role' => $r->role, 'quantity' => $r->quantity, 'instructions' => $r->instructions])->all();

                return $row;
            });
        }

        if ($section === 'deliverables') {
            $names = $this->directory->people($actor)->whereIn('members.id', $rows->pluck('responsible_id')->filter())->pluck('people.name', 'members.id');
            $titles = DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->whereIn('id', $rows->pluck('event_id')->filter())->pluck('title', 'id');
            $today = CarbonImmutable::now($this->directory->timezone($actor))->toDateString();
            $rows->through(function ($row) use ($names, $titles, $today) {
                $row->responsible_name = $names[$row->responsible_id] ?? null;
                $row->shoot_title = $titles[$row->event_id] ?? null;
                $row->overdue = $row->due_date !== null && $row->due_date < $today && ! in_array($row->status, ['completed', 'delivered', 'cancelled'], true);

                return $row;
            });

            return $rows->toArray() + ['show_deadlines' => $this->directory->showDeliverableDeadlines($actor)];
        }

        return $rows->toArray();
    }

    public function dashboard(MemberContext $actor, string $period): array
    {
        $this->access->authorize($actor);
        $zone = $this->directory->timezone($actor);
        $now = CarbonImmutable::now($zone);
        $start = match ($period) {
            'Weekly' => $now->startOfWeek(), 'Yearly' => $now->startOfYear(), default => $now->startOfMonth()
        };
        $end = match ($period) {
            'Weekly' => $start->addWeek(), 'Yearly' => $start->addYear(), default => $start->addMonth()
        };
        $query = DB::table('booking_events as e')->join('booking_projects as p', function ($join): void {
            $join->on('p.id', '=', 'e.project_id')->on('p.agency_id', '=', 'e.agency_id');
        })->where('e.agency_id', $actor->agencyReference)->whereNull('p.archived_at')->whereNotIn('p.status', ['draft', 'cancelled'])->whereIn('e.status', ['scheduled', 'in_progress', 'completed']);
        $count = (clone $query)->where('e.starts_at', '>=', $start->utc()->toIso8601String())->where('e.starts_at', '<', $end->utc()->toIso8601String())->count();
        $today = (clone $query)->where('e.starts_at', '<', $now->startOfDay()->addDay()->utc()->toIso8601String())->where('e.ends_at', '>', $now->startOfDay()->utc()->toIso8601String())->orderBy('e.starts_at')->orderBy('e.id')->limit(100)->get(['e.id', 'e.project_id', 'e.title', 'e.starts_at', 'e.ends_at', 'e.venue', 'p.title as project_title']);

        return ['shoots' => $count, 'today' => $today, 'from' => $start->toDateString(), 'to_exclusive' => $end->toDateString(), 'revenue' => null, 'pending' => null];
    }

    public function options(MemberContext $actor): array
    {
        $this->access->authorize($actor);

        return $this->directory->bookingLists($actor);
    }

    public function members(MemberContext $actor, string $search, int $page): array
    {
        $this->access->authorizeAny($actor, ['projects.crew.manage', 'projects.deliverables.manage']);

        return $this->directory->people($actor)->where('members.status', 'active')->where('members.onboarding_status', 'ready')->where('people.identity_status', 'active')->when($search !== '', fn ($q) => $q->where('people.name', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%'))->orderBy('people.name')->orderBy('members.id')->paginate(25, ['members.id', 'people.name'], 'page', $page)->toArray();
    }

    public function calendar(MemberContext $actor, array $input): array
    {
        $this->access->authorize($actor);
        $zone = $this->directory->timezone($actor);
        $from = CarbonImmutable::parse($input['from'], $zone)->startOfDay()->utc();
        $to = CarbonImmutable::parse($input['to'], $zone)->addDay()->startOfDay()->utc();
        abort_unless($to->greaterThan($from) && $from->diffInDays($to) <= 93, 422, 'Select a range of 1–93 days.');
        $query = DB::table('booking_events as e')->join('booking_projects as p', function ($join): void {
            $join->on('p.id', '=', 'e.project_id')->on('p.agency_id', '=', 'e.agency_id');
        })
            ->where('e.agency_id', $actor->agencyReference)->whereNull('p.archived_at')->where('e.starts_at', '<', $to->toIso8601String())->where('e.ends_at', '>', $from->toIso8601String());
        if (! empty($input['project_id'])) {
            $query->where('e.project_id', $input['project_id']);
        }
        if (! empty($input['status'])) {
            $query->where('e.status', $input['status']);
        }
        if (! empty($input['membership_id'])) {
            $this->access->authorize($actor, 'projects.crew.manage');
            $query->whereExists(function ($q) use ($actor, $input): void {
                $q->selectRaw('1')->from('booking_assignments as a')->whereColumn('a.event_id', 'e.id')->where('a.agency_id', $actor->agencyReference)->where('a.membership_id', $input['membership_id'])->whereNull('a.removed_at');
            });
        }

        return $query->orderBy('e.starts_at')->orderBy('e.id')->paginate(100, ['e.id', 'e.project_id', 'e.title', 'e.starts_at', 'e.ends_at', 'e.status', 'e.venue', 'p.title as project_title'], 'page', $input['page'] ?? 1)->toArray();
    }
}
