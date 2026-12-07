<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Contracts\SimulatedIdentityDelivery;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryRequest;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Services\AgencyAdministration;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\IdentityEmails;
use App\Modules\IdentityAndOrganizations\Services\IssueInvitationMessage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ManageInvitations
{
    public function __construct(private readonly AgencyAdministration $administration, private readonly AgencyAudit $audit, private readonly SimulatedIdentityDelivery $delivery, private readonly IssueInvitationMessage $messages) {}

    public function create(MemberContext $actor, array $input, bool $direct = false): AgencyInvitation
    {
        return $this->administration->mutate($actor, $direct ? 'employees.create' : 'employees.invite', function () use ($actor, $input): AgencyInvitation {
            $this->administration->authorize($actor, 'employees.invite');
            $roles = $this->administration->assignableRoles($actor, $input['role_ids']);
            $user = IdentityEmails::find($input['email'], true);
            $input['email'] = $user->email ?? IdentityEmails::canonical($input['email']);
            $pending = $user === null ? null : AgencyMembership::where('agency_id', $actor->agencyReference)->where('user_id', $user->id)->lockForUpdate()->first();
            $reissue = config('identity.lifecycle_enabled') === true && $pending !== null && $pending->status === 'suspended' && $pending->onboarding_status === 'pending_activation' && $user->identity_status === 'pending_activation';
            if ($pending !== null && ! $reissue) {
                throw ValidationException::withMessages(['email' => 'A membership already exists. Manage the existing membership instead.']);
            }
            if (AgencyInvitation::where('agency_id', $actor->agencyReference)->where('recipient_email', $input['email'])->where('status', 'pending')->where('expires_at', '>', now())->exists()) {
                throw ValidationException::withMessages(['email' => 'A pending invitation already exists.']);
            }
            $newIdentity = $user === null || $reissue;
            if ($user === null) {
                $user = User::create(['name' => $input['full_name'], 'email' => $input['email'], 'password' => Str::random(48)]);
                $user->forceFill(['identity_status' => 'pending_activation'])->save();
            }
            $membership = null;
            if ($newIdentity) {
                $membership = $pending ?? AgencyMembership::create(['agency_id' => $actor->agencyReference, 'user_id' => $user->id, 'status' => 'suspended', 'onboarding_status' => 'pending_activation', 'display_name' => $input['full_name'], 'contact_phone' => $input['phone'] ?? null]);
                $membership->roles()->sync(array_fill_keys(array_map(fn ($role) => $role->id, $roles), ['agency_id' => $actor->agencyReference]));
                $this->audit->record($actor, $reissue ? 'employee.activation_reissued' : 'employee.pending_account_created', 'membership', $membership->id);
            }
            $invitation = AgencyInvitation::create(['agency_id' => $actor->agencyReference, 'inviter_user_id' => $actor->principalReference, 'inviter_membership_id' => $actor->membershipReference,
                'intended_user_id' => $user->id, 'membership_id' => $membership?->id, 'recipient_name' => $input['full_name'], 'recipient_email' => $input['email'], 'contact_phone' => $input['phone'] ?? null,
                'onboarding_kind' => $newIdentity ? 'new_identity' : 'existing_identity', 'status' => 'pending', 'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
                'permission_snapshot' => array_values(array_unique(array_merge(...array_map(fn ($role) => $role->permissions->pluck('key')->all(), $roles)))),
                'delivery_status' => 'simulated', 'expires_at' => now()->addHours((int) config('identity.invitation_hours', 48))]);
            $invitation->roles()->attach(array_fill_keys(array_map(fn ($role) => $role->id, $roles), ['agency_id' => $actor->agencyReference]));
            $this->dispatch($actor, $invitation);
            $this->audit->record($actor, 'invitation.created', 'invitation', $invitation->id, ['delivery' => $invitation->delivery_status]);

            return $invitation->load('roles');
        });
    }

    public function transition(MemberContext $actor, string $id, bool $revoke): AgencyInvitation
    {
        return $this->administration->mutate($actor, 'employees.invite', function () use ($actor, $id, $revoke): AgencyInvitation {
            $invitation = AgencyInvitation::where('agency_id', $actor->agencyReference)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($invitation->status !== 'pending') {
                throw ValidationException::withMessages(['invitation' => 'Only pending invitations can be changed.']);
            }
            if ($revoke) {
                $invitation->update(['status' => 'revoked', 'revoked_at' => now(), 'token_hash' => hash('sha256', bin2hex(random_bytes(32))), 'local_proof_authorized_at' => null]);
            } else {
                $roles = $this->administration->assignableRoles($actor, $invitation->roles()->pluck('agency_roles.id')->all());
                $invitation->update(['token_hash' => hash('sha256', bin2hex(random_bytes(32))), 'expires_at' => now()->addHours((int) config('identity.invitation_hours', 48)),
                    'inviter_user_id' => $actor->principalReference, 'inviter_membership_id' => $actor->membershipReference, 'local_proof_authorized_at' => null,
                    'permission_snapshot' => array_values(array_unique(array_merge(...array_map(fn ($role) => $role->permissions->pluck('key')->all(), $roles))))]);
                $this->dispatch($actor, $invitation);
            }
            $this->audit->record($actor, $revoke ? 'invitation.revoked' : (config('identity.lifecycle_enabled') === true ? 'invitation.delivery_reissued' : 'invitation.resend_simulated'), 'invitation', $id, ['delivery' => $invitation->delivery_status]);

            return $invitation->load('roles');
        });
    }

    private function dispatch(MemberContext $actor, AgencyInvitation $invitation): void
    {
        if (config('identity.lifecycle_enabled') === true) {
            $this->messages->execute($invitation);
            $this->audit->record($actor, $invitation->onboarding_kind === 'new_identity' ? 'activation.requested' : 'invitation.delivery_requested', 'invitation', $invitation->id);
        } else {
            $receipt = $this->delivery->dispatch(new SimulatedDeliveryRequest('invitation', $actor->agencyReference, 'synthetic-recipient-label', $invitation->id));
            if (! $receipt->simulated) {
                throw new \LogicException('Unsupported delivery outcome.');
            }
        }
    }
}
