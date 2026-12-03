<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Repositories;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use Illuminate\Support\Facades\DB;

final class EloquentAgencyWorkspace implements AgencyWorkspace
{
    /** @return list<array{id: string, name: string, membership: string}> */
    public function eligibleAgencies(int $principal): array
    {
        return AgencyMembership::query()->with(['agency', 'roles'])->where('user_id', $principal)->where('status', 'active')
            ->whereHas('agency', fn ($query) => $query->where('status', 'active'))->when(config('identity.administration_enabled') === true, fn ($q) => $q->where('onboarding_status', 'ready')->whereHas('user', fn ($u) => $u->where('identity_status', 'active')))->get()->map(fn (AgencyMembership $membership): array => [
                'id' => $membership->agency_id,
                'name' => $membership->agency->name,
                'membership' => $membership->roles->where('agency_id', $membership->agency_id)->where('status', 'active')->pluck('name')->join(', ') ?: 'Agency member',
            ])->all();
    }

    public function allows(MemberContext $context, string $permission): bool
    {
        return DB::table('agency_memberships as m')
            ->join('agencies as a', 'a.id', '=', 'm.agency_id')
            ->when(config('identity.administration_enabled') === true, fn ($q) => $q->join('users as u', 'u.id', '=', 'm.user_id')->where('u.identity_status', 'active')->where('m.onboarding_status', 'ready'))
            ->join('agency_membership_roles as mr', function ($join) {
                $join->on('mr.membership_id', '=', 'm.id')->on('mr.agency_id', '=', 'm.agency_id');
            })
            ->join('agency_roles as r', function ($join) {
                $join->on('r.id', '=', 'mr.role_id')->on('r.agency_id', '=', 'm.agency_id');
            })
            ->join('agency_role_permissions as rp', function ($join) {
                $join->on('rp.role_id', '=', 'r.id')->on('rp.agency_id', '=', 'm.agency_id');
            })
            ->where('m.id', $context->membershipReference)->where('m.user_id', $context->principalReference)
            ->where('m.agency_id', $context->agencyReference)->where('m.status', 'active')->where('a.status', 'active')
            ->where('r.status', 'active')->where('rp.permission_key', $permission)->exists();
    }

    /** @return array{agency: array{id: string, name: string}, roles: list<string>} */
    public function dashboard(MemberContext $context): array
    {
        $membership = AgencyMembership::query()->with(['agency', 'roles'])->where('id', $context->membershipReference)
            ->where('agency_id', $context->agencyReference)->where('user_id', $context->principalReference)->where('status', 'active')
            ->whereHas('agency', fn ($query) => $query->where('status', 'active'))->firstOrFail();

        return ['agency' => ['id' => $membership->agency_id, 'name' => $membership->agency->name],
            'roles' => $membership->roles->where('agency_id', $context->agencyReference)->where('status', 'active')->pluck('name')->values()->all()];
    }
}
