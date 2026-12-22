<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use App\Modules\IdentityAndOrganizations\Services\IdentityEmails;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class RegisterAgencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:160'],
            'agency_name' => ['required', 'string', 'max:160'],
            'email' => ['required', ...IdentityEmails::validationRules(), 'unique:users,email', function ($attribute, $value, $fail): void {
                if (is_string($value) && IdentityEmails::matching($value)->exists()) {
                    $fail('Registration could not be completed with these details.');
                }
            }],
            'phone' => ['required', 'string', 'max:32', 'regex:/\A\+?(?=[0-9 ().-]*[0-9])[0-9 ().-]+\z/'],
            'password' => ['required', 'string', Password::min(12), 'confirmed', function ($attribute, $value, $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password must not exceed 72 bytes.');
                }
            }],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return ['email.unique' => 'Registration could not be completed with these details.'];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['full_name', 'agency_name', 'email', 'phone', 'password', 'password_confirmation'])) {
                $validator->errors()->add('request', 'Unexpected registration fields.');
            }
        }];
    }
}
