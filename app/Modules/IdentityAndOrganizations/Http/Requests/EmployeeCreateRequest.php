<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

final class EmployeeCreateRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['full_name' => ['required', 'string', 'max:160'], 'email' => ['required', 'string', 'email:rfc', 'max:254'], 'phone' => ['nullable', 'string', 'max:32'], 'role_ids' => ['required', 'array', 'list', 'min:1', 'max:30'], 'role_ids.*' => ['required', 'uuid', 'distinct:strict']];
    }
}
