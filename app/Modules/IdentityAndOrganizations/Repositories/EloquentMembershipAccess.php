<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Repositories;

use App\Modules\IdentityAndOrganizations\Contracts\MembershipAccess;
use App\Modules\IdentityAndOrganizations\DTOs\MemberCandidate;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use InvalidArgumentException;
use UnexpectedValueException;

final class EloquentMembershipAccess implements MembershipAccess
{
    public function candidatesForPrincipal(int $principalReference): array
    {
        if ($principalReference <= 0) {
            throw new InvalidArgumentException('Invalid principal reference.');
        }

        return AgencyMembership::query()->with(['agency', 'user'])->where('user_id', $principalReference)->orderBy('id')->get()
            ->map(function (AgencyMembership $membership) use ($principalReference): MemberCandidate {
                if ($membership->agency === null || $membership->user === null) {
                    throw new UnexpectedValueException('Invalid membership evidence.');
                }

                return new MemberCandidate($principalReference, $membership->agency_id, $membership->id,
                    $membership->status === 'active' && $membership->agency->status === 'active' && ($membership->onboarding_status ?? 'ready') === 'ready' && ($membership->user?->identity_status ?? 'active') === 'active');
            })->all();
    }
}
