<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

final class ActivateEmployeeRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['invitation_id' => ['required', 'uuid'], 'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'], 'password' => EstablishPasswordRules::rules(), 'password_confirmation' => ['required', 'string']];
    }
}
