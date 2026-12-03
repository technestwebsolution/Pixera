<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use Illuminate\Validation\Rules\Password;

final class EstablishPasswordRules
{
    public static function rules(): array
    {
        return ['required', 'string', Password::min(12), 'confirmed', function ($attribute, $value, $fail): void {
            if (is_string($value) && strlen($value) > 72) {
                $fail('The password must not exceed 72 bytes.');
            }
        }];
    }
}
