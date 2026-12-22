<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use App\Modules\IdentityAndOrganizations\Services\IdentityEmails;
use Illuminate\Validation\Rule;

final class AgencySettingsRequest extends AdministrationRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('contact_email') && is_string($this->input('contact_email'))) {
            $this->merge(['contact_email' => IdentityEmails::canonical($this->input('contact_email'))]);
        }
    }

    public function rules(): array
    {
        return ['name' => ['sometimes', 'required', 'string', 'max:160'], 'contact_email' => ['sometimes', 'required', ...IdentityEmails::validationRules()],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/\A\+?(?=[0-9 ().-]*[0-9])[0-9 ().-]+\z/'], 'address_line_1' => ['sometimes', 'nullable', 'string', 'max:200'], 'address_line_2' => ['sometimes', 'nullable', 'string', 'max:200'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'], 'region' => ['sometimes', 'nullable', 'string', 'max:100'], 'postal_code' => ['sometimes', 'nullable', 'string', 'max:32'],
            'country' => ['sometimes', 'nullable', 'string', 'max:100'], 'timezone' => ['sometimes', 'required', 'string', 'timezone:all'], 'currency' => ['sometimes', 'nullable', 'string', Rule::in(AgencyPreferences::CURRENCIES)]];
    }
}
