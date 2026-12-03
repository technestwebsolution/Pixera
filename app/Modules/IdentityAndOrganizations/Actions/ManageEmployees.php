<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Services\AgencyAdministration;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use Illuminate\Validation\ValidationException;

final class ManageEmployees
{
    public function __construct(private readonly AgencyAdministration $administration, private readonly AgencyAudit $audit) {}

    public function update(MemberContext $actor, string $id, array $input): AgencyMembership
    {
        return $this->administration->mutate($actor, 'employees.update', function () use ($actor, $id, $input): AgencyMembership {
            $member = AgencyMembership::where('agency_id', $actor->agencyReference)->whereKey($id)->lockForUpdate()->firstOrFail();
            $member->fill(array_intersect_key($input, array_flip(['display_name', 'contact_phone'])))->save();
            if (array_key_exists('role_ids', $input)) {
                $roles = $this->administration->assignableRoles($actor, $input['role_ids'], true);
                $member->roles()->sync(array_fill_keys(array_map(fn ($role) => $role->id, $roles), ['agency_id' => $actor->agencyReference]));
            }
            $this->audit->record($actor, 'membership.updated', 'membership', $id, ['fields' => array_keys($input)]);

            return $member->load(['user', 'roles', 'latestInvitation']);
        });
    }

    public function status(MemberContext $actor, string $id, bool $activate): AgencyMembership
    {
        return $this->administration->mutate($actor, $activate ? 'employees.update' : 'employees.deactivate', function () use ($actor, $id, $activate): AgencyMembership {
            $member = AgencyMembership::with('user')->where('agency_id', $actor->agencyReference)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($activate && ($member->onboarding_status !== 'ready' || $member->user->identity_status !== 'active')) {
                throw ValidationException::withMessages(['onboarding' => 'Pending accounts must complete authorized activation first.']);
            }
            $member->update(['status' => $activate ? 'active' : 'suspended']);
            $this->audit->record($actor, $activate ? 'membership.activated' : 'membership.deactivated', 'membership', $id);

            return $member->load(['user', 'roles', 'latestInvitation']);
        });
    }
}
