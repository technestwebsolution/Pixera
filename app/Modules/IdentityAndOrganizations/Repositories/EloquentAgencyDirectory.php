<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Repositories;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class EloquentAgencyDirectory implements AgencyDirectory
{
    public function employees(MemberContext $context, array $filters): LengthAwarePaginator
    {
        $q = AgencyMembership::with(['user:id,name,email,email_verified_at,identity_status', 'roles:id,agency_id,name,status', 'latestInvitation:id,membership_id,status,expires_at'])->where('agency_id', $context->agencyReference);
        if ($filters['search'] ?? null) {
            $search = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']).'%';
            $q->where(fn ($q) => $q->where('display_name', 'like', $search)->orWhereHas('user', fn ($u) => $u->where('name', 'like', $search)->orWhere('email', 'like', $search)));
        }
        if ($filters['status'] ?? null) {
            $q->where('status', $filters['status']);
        }
        if ($filters['role_id'] ?? null) {
            $q->whereHas('roles', fn ($q) => $q->where('agency_roles.agency_id', $context->agencyReference)->where('agency_roles.id', $filters['role_id']));
        }

        return $q->orderBy('created_at')->orderBy('id')->paginate($filters['per_page'] ?? 20);
    }

    public function employee(MemberContext $context, string $id): AgencyMembership
    {
        return AgencyMembership::with(['user', 'roles', 'latestInvitation'])->where('agency_id', $context->agencyReference)->whereKey($id)->firstOrFail();
    }

    public function roles(MemberContext $context, array $filters): LengthAwarePaginator
    {
        return AgencyRole::with('permissions')->withCount('members')->where('agency_id', $context->agencyReference)->orderBy('name')->paginate($filters['per_page'] ?? 20);
    }

    public function role(MemberContext $context, string $id): AgencyRole
    {
        return AgencyRole::with('permissions')->withCount('members')->where('agency_id', $context->agencyReference)->whereKey($id)->firstOrFail();
    }

    public function invitations(MemberContext $context, array $filters): LengthAwarePaginator
    {
        $q = AgencyInvitation::with('roles')->where('agency_id', $context->agencyReference);
        if (($filters['status'] ?? null) === 'expired') {
            $q->where('status', 'pending')->where('expires_at', '<=', now());
        } elseif ($filters['status'] ?? null) {
            $q->where('status', $filters['status']);
            if ($filters['status'] === 'pending') {
                $q->where('expires_at', '>', now());
            }
        }

        return $q->orderByDesc('created_at')->orderBy('id')->paginate($filters['per_page'] ?? 20);
    }

    public function audit(MemberContext $context, array $filters): LengthAwarePaginator
    {
        $query = IdentityAuditEvent::where('agency_id', $context->agencyReference);
        if (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
            $timezone = Agency::whereKey($context->agencyReference)->value('timezone');
            if (! empty($filters['date_from'])) {
                $query->where('created_at', '>=', CarbonImmutable::createFromFormat('!Y-m-d', $filters['date_from'], $timezone)->utc());
            }
            if (! empty($filters['date_to'])) {
                $query->where('created_at', '<', CarbonImmutable::createFromFormat('!Y-m-d', $filters['date_to'], $timezone)->addDay()->utc());
            }
        }
        foreach (['actor_user_id', 'event'] as $key) {
            if (! empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (! empty($filters['search'])) {
            $query->where('event', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']).'%');
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 20);
    }

    public function peopleSummary(MemberContext $context): array
    {
        $localException = app()->environment('local') && config('identity.allow_unverified_local') === true;
        $counts = AgencyMembership::query()->join('users', 'users.id', '=', 'agency_memberships.user_id')
            ->where('agency_memberships.agency_id', $context->agencyReference)
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN agency_memberships.status <> 'removed' THEN 1 ELSE 0 END) as applicable,
                SUM(CASE WHEN agency_memberships.status = 'active' AND agency_memberships.onboarding_status = 'ready'
                    AND users.identity_status = 'active' AND (users.email_verified_at IS NOT NULL OR ? = 1) THEN 1 ELSE 0 END) as joined", [$localException ? 1 : 0])->first();

        return [
            'total' => (int) $counts->getAttribute('total'),
            'applicable' => (int) $counts->getAttribute('applicable'),
            'joined' => (int) $counts->getAttribute('joined'),
        ];
    }
}
