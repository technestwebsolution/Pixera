<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

final class ResetIdentityPasswordRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email:rfc', 'max:254'], 'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'], 'password' => EstablishPasswordRules::rules(), 'password_confirmation' => ['required', 'string']];
    }
}
