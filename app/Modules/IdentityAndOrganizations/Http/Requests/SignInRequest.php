<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SignInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email:rfc', 'max:254'], 'password' => ['present', 'string']];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! is_string($this->input('password')) || $this->input('password') === '') {
                $validator->errors()->add('password', 'Enter your password.');
            }
            if (array_diff(array_keys($this->all()), ['email', 'password'])) {
                $validator->errors()->add('request', 'Unexpected sign-in fields.');
            }
        }];
    }
}
