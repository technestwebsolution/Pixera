<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

final class VerifyIdentityEmailRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['verification_url' => ['required', 'string', 'max:4096']];
    }
}
