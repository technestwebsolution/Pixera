<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Repositories;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Contracts\PlatformDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Services\PlatformAccess;
use App\Modules\IdentityAndOrganizations\Services\PlatformAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentPlatformDirectory implements PlatformDirectory
{
    public function __construct(private readonly PlatformAccess $access, private readonly PlatformAudit $audit) {}

    public function dashboard(PlatformContext $actor): array
    {
        $this->access->authorize($actor, 'platform.dashboard.view');

        return ['metrics' => ['agencies' => Agency::count(), 'active_agencies' => Agency::where('status', 'active')->count(),
            'suspended_agencies' => Agency::where('status', 'suspended')->count(), 'global_users' => User::count(),
            'memberships' => AgencyMembership::count(), 'active_memberships' => AgencyMembership::where('status', 'active')->count(),
            'pending_memberships' => AgencyMembership::where('onboarding_status', 'pending_activation')->count()],
            'recent_activity' => in_array('platform.audit.view', $this->access->capabilities($actor), true) ? DB::table('platform_audit_events')->orderByDesc('id')->limit(5)->get(['event', 'agency_id', 'target_reference', 'created_at'])->toArray() : [],
            'recent_agencies' => Agency::select(['id', 'name', 'status', 'created_at'])->latest('created_at')->orderByDesc('id')->limit(5)->get()->toArray()];
    }

    public function agencies(PlatformContext $actor, array $filters): LengthAwarePaginator
    {
        $this->access->authorize($actor, 'platform.agencies.view');
        $q = Agency::query()->withCount('memberships');
        if ($s = $filters['search'] ?? null) {
            $q->where(function ($q) use ($s) {
                $q->where('name', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('contact_email', 'like', '%'.addcslashes($s, '%_\\').'%');
                if (Str::isUuid($s)) {
                    $q->orWhere('id', $s);
                }
            });
        }
        if ($s = $filters['status'] ?? null) {
            $q->where('status', $s);
        }

        $rows = $q->orderBy(in_array($filters['sort'] ?? '', ['name', 'created_at'], true) ? $filters['sort'] : 'created_at', ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc')->orderBy('id')->paginate($filters['per_page'] ?? 20);
        if (config('tenancy.enabled')) {
            $statuses = app(TenantStatus::class)->many($rows->pluck('id')->all());
            $rows->getCollection()->each(fn (Agency $agency) => $agency->setAttribute('tenant_status', $statuses[$agency->id] ?? ['status' => 'pending']));
        }

        return $rows;
    }

    public function agency(PlatformContext $actor, string $id): Agency
    {
        $this->access->authorize($actor, 'platform.agencies.view');
        $row = Agency::withCount('memberships')->findOrFail($id);
        $row->setAttribute('agency_activity', in_array('platform.audit.view', $this->access->capabilities($actor), true) ? DB::table('identity_audit_events')->where('agency_id', $id)->orderByDesc('id')->limit(10)->get(['id', 'event', 'actor_user_id', 'created_at'])->all() : []);
        $row->setAttribute('platform_roles', AgencyRole::where('agency_id', $id)->select(['id', 'name', 'status'])->get()->toArray());
        $row->setAttribute('platform_activity', in_array('platform.audit.view', $this->access->capabilities($actor), true) ? DB::table('platform_audit_events')->where('agency_id', $id)->orderByDesc('id')->limit(10)->get(['id', 'event', 'target_reference', 'created_at', 'changes'])->map(function ($item) {
            $item->changes = json_decode($item->changes, true);

            return $item;
        })->all() : []);

        return $row;
    }

    public function memberships(PlatformContext $actor, string $agency, array $filters): LengthAwarePaginator
    {
        $this->access->authorize($actor, 'platform.memberships.view');
        Agency::findOrFail($agency);

        $members = AgencyMembership::with(['user', 'roles', 'latestInvitation'])->where('agency_id', $agency)->orderBy('id')->paginate($filters['per_page'] ?? 20);
        $this->audit->record($actor, 'platform.memberships.viewed', 'agency', $agency, $agency, ['page' => $members->currentPage(), 'returned' => $members->count()]);

        return $members;
    }

    public function membership(PlatformContext $actor, string $agency, string $id): AgencyMembership
    {
        $this->access->authorize($actor, 'platform.memberships.view');

        $member = AgencyMembership::with(['user', 'roles', 'latestInvitation'])->where('agency_id', $agency)->whereKey($id)->firstOrFail();
        $this->audit->record($actor, 'platform.membership.viewed', 'membership', $id, $agency);

        return $member;
    }

    public function audit(PlatformContext $actor, array $filters): LengthAwarePaginator
    {
        $this->access->authorize($actor, 'platform.audit.view');
        $q = DB::table('platform_audit_events');
        foreach (['event', 'actor_user_id', 'agency_id'] as $key) {
            if ($filters[$key] ?? null) {
                $q->where($key, $filters[$key]);
            }
        }
        if ($filters['from'] ?? null) {
            $q->where('created_at', '>=', $filters['from'].' 00:00:00');
        }
        if ($filters['to'] ?? null) {
            $q->where('created_at', '<=', $filters['to'].' 23:59:59');
        }

        return $q->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 20);
    }
}
