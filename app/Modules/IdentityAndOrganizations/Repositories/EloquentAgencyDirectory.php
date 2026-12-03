<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Repositories;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class EloquentAgencyDirectory implements AgencyDirectory
{
    public function employees(MemberContext $context, array $filters): LengthAwarePaginator
    {
        $q = AgencyMembership::with(['user', 'roles', 'latestInvitation'])->where('agency_id', $context->agencyReference);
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
        return IdentityAuditEvent::where('agency_id', $context->agencyReference)->orderByDesc('created_at')->orderBy('id')->paginate($filters['per_page'] ?? 20);
    }
}
