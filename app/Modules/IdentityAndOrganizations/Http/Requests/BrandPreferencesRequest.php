<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

final class BrandPreferencesRequest extends AdministrationRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('whatsapp_phone'))) {
            $this->merge(['whatsapp_phone' => preg_replace('/[\s()\-]/', '', $this->input('whatsapp_phone'))]);
        }
        if (is_string($this->input('instagram_username'))) {
            $this->merge(['instagram_username' => ltrim(trim($this->input('instagram_username')), '@')]);
        }
    }

    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:0'],
            'whatsapp_phone' => ['sometimes', 'nullable', 'string', 'regex:/\A\+[1-9][0-9]{6,14}\z/'],
            'instagram_username' => ['sometimes', 'nullable', 'string', 'regex:/\A[A-Za-z0-9_](?:[A-Za-z0-9_.]{0,28}[A-Za-z0-9_])?\z/', 'not_regex:/\.\./'],
            'client_brand_color' => ['sometimes', 'nullable', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'short_description' => ['sometimes', 'nullable', 'string', 'max:160'],
            'about_us' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'show_deliverable_deadlines' => ['sometimes', 'nullable', 'boolean'],
            ...(config('workforce.enabled') ? [
                'shift_start' => ['required_with:shift_end', 'nullable', 'date_format:H:i'],
                'shift_end' => ['required_with:shift_start', 'nullable', 'date_format:H:i', 'after:shift_start'],
                'office_location' => ['sometimes', 'nullable', 'string', 'max:200'],
            ] : []),
        ];
    }
}
