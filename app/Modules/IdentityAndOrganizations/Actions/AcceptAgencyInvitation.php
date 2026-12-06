<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Services\AgencyAdministration;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\IdentityLifecycleGate;
use App\Modules\IdentityAndOrganizations\Services\InvitationAuthority;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AcceptAgencyInvitation
{
    public function __construct(private readonly IdentityLifecycleGate $gate, private readonly InvitationAuthority $authority, private readonly AgencyAdministration $administration, private readonly AgencyAudit $audit) {}

    public function execute(string $id, string $purpose, #[\SensitiveParameter] string $token, ?int $principal = null, #[\SensitiveParameter] ?string $password = null): void
    {
        $this->gate->requireProof();
        abort_unless(config('identity.administration_enabled') === true, 503);
        $hint = AgencyInvitation::find($id);
        if ($hint === null) {
            $this->invalid();
        }
        try {
            DB::transaction(function () use ($hint, $id, $purpose, $token, $principal, $password): void {
                $agency = Agency::whereKey($hint->agency_id)->lockForUpdate()->firstOrFail();
                $user = User::whereKey($hint->intended_user_id)->lockForUpdate()->firstOrFail();
                $invitation = AgencyInvitation::whereKey($id)->where('agency_id', $agency->id)->lockForUpdate()->firstOrFail();
                if ($agency->status !== 'active' || $invitation->intended_user_id !== $user->id || $invitation->recipient_email !== $user->email ||
                 $invitation->status !== 'pending' || $invitation->expires_at->isPast() || $invitation->token_purpose !== $purpose ||
                 $invitation->delivery_status !== 'transport_accepted' || $invitation->transport_accepted_at === null ||
                 ! is_string($invitation->authority_hash) || ! hash_equals($invitation->authority_hash, $this->authority->digest($invitation)) ||
                 ! hash_equals($invitation->token_hash, $this->authority->tokenHash($id, $purpose, $token))) {
                    $this->invalid();
                }
                $actor = new MemberContext($invitation->inviter_user_id, $agency->id, $invitation->inviter_membership_id);
                $this->administration->authorize($actor, 'employees.invite');
                $roles = $this->administration->assignableRoles($actor, $invitation->roles()->pluck('agency_roles.id')->all());
                $current = array_values(array_unique(array_merge(...array_map(fn ($role) => $role->permissions->pluck('key')->all(), $roles))));
                if (array_diff($current, $invitation->permission_snapshot)) {
                    $this->invalid();
                }
                $membership = AgencyMembership::where('agency_id', $agency->id)->where('user_id', $user->id)->lockForUpdate()->first();
                if ($purpose === 'activation' && $invitation->onboarding_kind === 'new_identity') {
                    if ($user->identity_status !== 'pending_activation' || ! is_string($password) || $password === '' || $membership === null ||
                     $membership->id !== $invitation->membership_id || $membership->onboarding_status !== 'pending_activation' || $membership->status !== 'suspended') {
                        $this->invalid();
                    }
                    $expectedRoleIds = array_map(fn ($role) => $role->id, $roles);
                    $pendingRoleIds = $membership->roles()->pluck('agency_roles.id')->all();
                    sort($expectedRoleIds, SORT_STRING);
                    sort($pendingRoleIds, SORT_STRING);
                    if ($expectedRoleIds !== $pendingRoleIds) {
                        $this->invalid();
                    }
                    $user->forceFill(['password' => $password, 'identity_status' => 'active', 'email_verified_at' => now(), 'remember_token' => Str::random(60)])->save();
                    $membership->update(['status' => 'active', 'onboarding_status' => 'ready']);
                    $this->audit->identity($user->id, 'employee.activation_completed', 'user', (string) $user->id, $agency->id);
                    $this->audit->identity($user->id, 'email.verification_completed', 'user', (string) $user->id, $agency->id);
                } elseif ($purpose === 'invitation' && $invitation->onboarding_kind === 'existing_identity') {
                    if ($principal !== $user->id || $user->identity_status !== 'active' || $membership !== null || $password !== null) {
                        $this->invalid();
                    }
                    $membership = AgencyMembership::create(['agency_id' => $agency->id, 'user_id' => $user->id, 'status' => 'active', 'onboarding_status' => 'ready', 'display_name' => $invitation->recipient_name, 'contact_phone' => $invitation->contact_phone]);
                } else {
                    $this->invalid();
                }
                $membership->roles()->sync(array_fill_keys(array_map(fn ($role) => $role->id, $roles), ['agency_id' => $agency->id]));
                $invitation->update(['status' => 'accepted', 'accepted_at' => now(), 'membership_id' => $membership->id, 'token_hash' => hash('sha256', bin2hex(random_bytes(32)))]);
                $this->audit->identity($user->id, 'invitation.accepted', 'invitation', $id, $agency->id);
                $this->administration->assertAdministrator($agency->id);
            });
        } catch (ValidationException|HttpException $failure) {
            $this->audit->identity(null, 'invitation.rejected', 'invitation', $id, $hint->agency_id);
            throw $failure;
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['token' => 'This link is invalid, expired or unavailable.']);
    }
}
