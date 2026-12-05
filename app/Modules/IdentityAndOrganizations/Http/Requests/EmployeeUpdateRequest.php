<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

final class EmployeeUpdateRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['display_name' => ['sometimes', 'nullable', 'string', 'max:160'], 'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32'], 'role_ids' => ['sometimes', 'array', 'list', 'max:30'], 'role_ids.*' => ['required', 'uuid', 'distinct:strict']];
    }
}
