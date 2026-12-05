<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use Illuminate\Validation\Rule;

final class AgencyAuditRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return [
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', Rule::when($this->filled('date_from'), 'after_or_equal:date_from')],
            'actor_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'event' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/\A[a-z0-9_.-]+\z/'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
