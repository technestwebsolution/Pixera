<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Services\AgencyAdministration;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\PlatformAccess;
use App\Modules\IdentityAndOrganizations\Services\PlatformAudit;
use Illuminate\Validation\ValidationException;

final class ManageEmployees
{
    public function __construct(private readonly AgencyAdministration $administration, private readonly AgencyAudit $audit) {}

    public function update(MemberContext $actor, string $id, array $input): AgencyMembership
    {
        return $this->administration->mutate($actor, 'employees.update', function () use ($actor, $id, $input) {
            $roles = array_key_exists('role_ids', $input) ? $this->administration->assignableRoles($actor, $input['role_ids'], true) : null;
            $member = $this->updateRecord($actor->agencyReference, $id, $input, $roles);
            $this->audit->record($actor, 'membership.updated', 'membership', $id, ['fields' => array_keys($input)]);

            return $member;
        });
    }

    public function status(MemberContext $actor, string $id, bool $activate): AgencyMembership
    {
        return $this->administration->mutate($actor, $activate ? 'employees.update' : 'employees.deactivate', function () use ($actor, $id, $activate) {
            return $this->statusRecord($actor->agencyReference, $id, $activate, fn ($event, $type, $target, $changes) => $this->audit->record($actor, $event, $type, $target, $changes));
        });
    }

    public function platform(PlatformContext $actor, string $agency, string $id, array $input, ?bool $active, PlatformAccess $access, PlatformAudit $audit): AgencyMembership
    {
        return $access->mutate($actor, $active === null ? 'platform.memberships.update' : 'platform.memberships.status', function () use ($actor, $agency, $id, $input, $active, $access, $audit) {
            $target = Agency::whereKey($agency)->lockForUpdate()->firstOrFail();
            abort_unless($target->status === 'active', 422, 'Reactivate the agency before membership changes.');
            $record = fn ($event, $type, $reference, $changes) => $audit->record($actor, 'platform.'.$event, $type, $reference, $agency, $changes + ['reason' => $input['reason']]);
            if ($active === null) {
                $roles = null;
                if (array_key_exists('role_ids', $input)) {
                    $access->authorize($actor, 'platform.memberships.roles');
                    $roles = AgencyRole::with('permissions')->where('agency_id', $agency)->where('status', 'active')->whereIn('id', $input['role_ids'])->get()->all();
                    if (count($roles) !== count(array_unique($input['role_ids']))) {
                        throw ValidationException::withMessages(['role_ids' => 'Select distinct active roles from the target agency.']);
                    }
                }
                $member = $this->updateRecord($agency, $id, $input, $roles);
                $record('membership.updated', 'membership', $id, ['fields' => array_keys($input)]);
            } else {
                $member = $this->statusRecord($agency, $id, $active, $record);
            }
            $this->administration->assertAdministrator($agency);

            return $member;
        });
    }

    private function updateRecord(string $agency, string $id, array $input, ?array $roles): AgencyMembership
    {
        $member = AgencyMembership::where('agency_id', $agency)->whereKey($id)->lockForUpdate()->firstOrFail();
        $member->fill(array_intersect_key($input, array_flip(['display_name', 'contact_phone'])))->save();
        if ($roles !== null) {
            $member->roles()->sync(array_fill_keys(array_map(fn ($role) => $role->id, $roles), ['agency_id' => $agency]));
        }

        return $member->load(['user', 'roles', 'latestInvitation']);
    }

    private function statusRecord(string $agency, string $id, bool $activate, \Closure $record): AgencyMembership
    {
        $member = AgencyMembership::with('user')->where('agency_id', $agency)->whereKey($id)->lockForUpdate()->firstOrFail();
        if ($activate && ($member->onboarding_status !== 'ready' || $member->user->identity_status !== 'active')) {
            throw ValidationException::withMessages(['onboarding' => 'Pending accounts must complete authorized activation first.']);
        }
        if (! $activate && $member->onboarding_status === 'pending_activation') {
            foreach (AgencyInvitation::where('agency_id', $agency)->where('membership_id', $id)->where('status', 'pending')->lockForUpdate()->get() as $invitation) {
                $invitation->update(['status' => 'revoked', 'revoked_at' => now(), 'token_hash' => hash('sha256', bin2hex(random_bytes(32)))]);
                $record('invitation.revoked', 'invitation', $invitation->id, ['reason' => 'membership_deactivated']);
            }
        }
        $member->update(['status' => $activate ? 'active' : 'suspended']);
        $record($activate ? 'membership.activated' : 'membership.deactivated', 'membership', $id, []);

        return $member->load(['user', 'roles', 'latestInvitation']);
    }
}
