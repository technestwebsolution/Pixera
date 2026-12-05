<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;

final class InvitationAuthority
{
    public function digest(AgencyInvitation $invitation): string
    {
        $roles = $invitation->roles()->pluck('agency_roles.id')->all();
        sort($roles, SORT_STRING);
        $permissions = $invitation->permission_snapshot;
        sort($permissions, SORT_STRING);

        return hash_hmac('sha256', json_encode(['invitation' => $invitation->id, 'agency' => $invitation->agency_id, 'user' => $invitation->intended_user_id,
            'membership' => $invitation->membership_id, 'email' => $invitation->recipient_email, 'kind' => $invitation->onboarding_kind, 'purpose' => $invitation->token_purpose,
            'inviter' => $invitation->inviter_user_id, 'inviter_membership' => $invitation->inviter_membership_id, 'expires' => $invitation->expires_at->getTimestamp(),
            'roles' => $roles, 'permissions' => $permissions], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function tokenHash(string $id, string $purpose, #[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $purpose."\0".$id."\0".$token);
    }
}
