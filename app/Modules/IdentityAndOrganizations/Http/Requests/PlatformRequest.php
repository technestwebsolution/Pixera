<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use Illuminate\Validation\Rule;

final class PlatformRequest extends AdministrationRequest
{
    public function rules(): array
    {
        $action = $this->route()->getActionMethod();
        if ($this->isMethod('GET')) {
            return ['search' => ['sometimes', 'nullable', 'string', 'max:160'], 'status' => ['sometimes', 'nullable', Rule::in(['active', 'suspended'])],
                'sort' => ['sometimes', Rule::in(['name', 'created_at'])], 'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
                'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
                'event' => ['sometimes', 'string', 'max:100'], 'actor_user_id' => ['sometimes', 'integer', 'min:1'], 'agency_id' => ['sometimes', 'uuid'],
                'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from']];
        }
        if (in_array($action, ['suspend', 'reactivate', 'activate', 'deactivate'], true)) {
            return ['reason' => ['required', 'string', 'min:5', 'max:500']];
        }
        if ($action === 'updateMembership') {
            return ['display_name' => ['sometimes', 'nullable', 'string', 'max:160'], 'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
                'role_ids' => ['sometimes', 'array', 'max:30'], 'role_ids.*' => ['required', 'uuid', 'distinct'], 'reason' => ['required', 'string', 'min:5', 'max:500']];
        }
        if ($action === 'saveSettings') {
            return ['display_name' => ['sometimes', 'required', 'string', 'max:160'], 'support_email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
                'support_phone' => ['sometimes', 'nullable', 'string', 'max:32'], 'default_timezone' => ['sometimes', 'required', 'timezone:all'],
                'default_currency' => ['sometimes', 'required', Rule::in(AgencyPreferences::CURRENCIES)]];
        }

        return (new AgencySettingsRequest)->rules();
    }
}
