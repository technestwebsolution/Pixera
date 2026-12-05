<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

final class AcceptInvitationRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D']];
    }
}
