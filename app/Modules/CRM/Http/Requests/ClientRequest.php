<?php

namespace App\Modules\CRM\Http\Requests;

use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;
use Illuminate\Validation\Rule;

final class ClientRequest extends AdministrationRequest
{
    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['name', 'phone', 'email', 'city', 'notes'] as $key) {
            if (is_string($this->input($key))) {
                $values[$key] = trim($this->input($key));
            }
        }
        if (isset($values['phone'])) {
            $values['phone'] = preg_replace('/[ ().-]/', '', $values['phone']);
        }
        if (isset($values['email'])) {
            $values['email'] = mb_strtolower($values['email']);
        }
        $this->merge(array_map(fn ($v) => $v === '' ? null : $v, $values));
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter 6 to 15 digits, optionally starting with +.'];
    }

    public function rules(): array
    {
        $fields = ['name' => ['required', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:32', 'regex:/\A\+?[0-9]{6,15}\z/'], 'email' => ['nullable', 'email:rfc', 'max:254'], 'city' => ['nullable', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:5000']];

        return match ($this->route('operation')) {
            'lead-options' => [
                'lead_id' => ['sometimes', 'uuid'],
                'search' => ['sometimes', 'nullable', 'string', 'max:160'],
                'page' => ['sometimes', 'integer', 'between:1,10000'],
            ],
            'create' => $fields + [
                'lead_id' => ['required', 'uuid'],
                'expected_revision' => ['required', 'integer', 'min:1'],
                'request_key' => ['required', 'uuid'],
                'duplicate_reviewed' => ['sometimes', 'boolean'],
            ],
            'update' => array_map(fn ($r) => ['sometimes', ...$r], $fields) + ['expected_revision' => ['required', 'integer', 'min:1'], 'duplicate_reviewed' => ['sometimes', 'boolean']],
            'archive','restore' => ['expected_revision' => ['required', 'integer', 'min:1']],
            'convert' => ['reason' => ['nullable', 'string', 'max:2000'], 'expected_revision' => ['required', 'integer', 'min:1'], 'client_id' => ['nullable', 'uuid'], 'create_new' => ['sometimes', 'boolean'], 'duplicate_reviewed' => ['sometimes', 'boolean']],
            default => ['search' => ['sometimes', 'nullable', 'string', 'max:160'], 'phone' => ['sometimes', 'nullable', 'string', 'max:32'], 'email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'], 'status' => ['sometimes', Rule::in(['active', 'archived', 'all'])], 'sort' => ['sometimes', Rule::in(['newest', 'oldest', 'name'])], 'page' => ['sometimes', 'integer', 'between:1,10000']],
        };
    }
}
