<?php

declare(strict_types=1);

namespace App\Modules\CRM\Http\Requests;

use App\Modules\CRM\Services\LeadPermissions;
use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;
use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use Illuminate\Validation\Rule;

final class LeadRequest extends AdministrationRequest
{
    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['name', 'email', 'phone', 'event_name', 'notes', 'reason', 'message'] as $key) {
            if (is_string($this->input($key))) {
                $values[$key] = trim($this->input($key));
            }
        }
        if (isset($values['email'])) {
            $values['email'] = mb_strtolower($values['email']);
        }
        if (isset($values['phone'])) {
            $values['phone'] = preg_replace('/[ ().-]/', '', $values['phone']);
        }
        $this->merge($values);
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter 6 to 15 digits, optionally starting with +.',
            'estimated_value.regex' => 'Enter up to nine digits and two decimal places.',
            'follow_up_date.required_with' => 'Choose a date for this follow-up time.',
        ];
    }

    public function rules(): array
    {
        $revision = ['required', 'integer', 'min:1'];
        $date = ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2199-12-31'];
        $fields = [
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'regex:/\A\+?[0-9]{6,15}\z/'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'event_name' => ['nullable', 'string', 'max:200'], 'event_date' => $date,
            'estimated_value' => ['nullable', 'string', 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/'],
            'currency' => ['nullable', Rule::in(AgencyPreferences::CURRENCIES)],
            'source_id' => ['nullable', 'uuid'], 'assigned_membership_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];

        return match ($this->route('operation')) {
            'create' => $fields + ['request_key' => ['required', 'uuid'], 'follow_up_date' => ['required_with:follow_up_time', ...$date], 'follow_up_time' => ['nullable', 'date_format:H:i']],
            'update' => array_map(fn ($rules) => array_merge(['sometimes'], $rules), $fields) + ['expected_revision' => $revision],
            'stage' => ['stage' => ['required', Rule::in(LeadPermissions::STAGES)], 'reason' => ['nullable', 'string', 'max:2000'], 'expected_revision' => $revision],
            'assignment' => ['assigned_membership_id' => ['present', 'nullable', 'uuid'], 'expected_revision' => $revision],
            'archive', 'restore' => ['expected_revision' => $revision],
            'note' => ['message' => ['required', 'string', 'max:10000'], 'expected_revision' => $revision],
            'schedule', 'reschedule' => ['due_date' => ['required', ...$date], 'due_time' => ['nullable', 'date_format:H:i'], 'expected_revision' => $revision],
            'complete', 'cancel' => ['completion_note' => ['nullable', 'string', 'max:2000'], 'expected_revision' => $revision],
            'duplicates' => ['phone' => ['sometimes', 'nullable', 'string', 'regex:/\A\+?[0-9]{6,15}\z/'], 'email' => ['sometimes', 'nullable', 'email:rfc', 'max:254']],
            'options' => ['lookup_page' => ['sometimes', 'integer', 'between:1,10000']],
            default => [
                'search' => ['sometimes', 'nullable', 'string', 'max:160'],
                'stage' => ['sometimes', 'nullable', Rule::in(LeadPermissions::STAGES)],
                'source_id' => ['sometimes', 'nullable', 'uuid'], 'assigned_membership_id' => ['sometimes', 'nullable', 'uuid'],
                'mine' => ['sometimes', 'boolean'], 'archived' => ['sometimes', 'boolean'],
                'event_from' => ['sometimes', ...$date], 'event_to' => ['sometimes', ...$date, Rule::when($this->filled('event_from'), 'after_or_equal:event_from')],
                'follow_from' => ['sometimes', ...$date], 'follow_to' => ['sometimes', ...$date, Rule::when($this->filled('follow_from'), 'after_or_equal:follow_from')],
                'follow_status' => ['sometimes', 'nullable', Rule::in(['today', 'upcoming', 'overdue', 'completed', 'cancelled'])],
                'sort' => ['sometimes', Rule::in(['created_at', 'event_date', 'follow_date', 'value_minor'])],
                'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
                'page' => ['sometimes', 'integer', 'between:1,100000'], 'follow_page' => ['sometimes', 'integer', 'between:1,100000']],
        };
    }
}
