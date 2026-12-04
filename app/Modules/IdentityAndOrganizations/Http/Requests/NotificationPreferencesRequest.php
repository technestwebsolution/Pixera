<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use App\Modules\IdentityAndOrganizations\Services\SettingsCatalog;
use Illuminate\Validation\Rule;

final class NotificationPreferencesRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return array_merge(array_fill_keys(SettingsCatalog::NOTIFICATION_TOPICS, ['sometimes', 'nullable', 'boolean']), [
            'expected_revision' => ['required', 'integer', 'min:0'],
            'quiet_hours_enabled' => ['required', 'boolean'],
            'quiet_start' => ['nullable', Rule::requiredIf(fn () => $this->boolean('quiet_hours_enabled')), 'date_format:H:i'],
            'quiet_end' => ['nullable', Rule::requiredIf(fn () => $this->boolean('quiet_hours_enabled')), 'date_format:H:i', 'different:quiet_start'],
            'timezone' => ['nullable', Rule::requiredIf(fn () => $this->boolean('quiet_hours_enabled')), 'timezone:all', 'max:100'],
        ]);
    }
}
