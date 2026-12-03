<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use App\Modules\IdentityAndOrganizations\Services\PermissionCatalog;
use Illuminate\Validation\Rule;

final class AgencyRoleRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'required', 'string', 'max:100'], 'description' => ['sometimes', 'nullable', 'string', 'max:255'], 'status' => ['sometimes', Rule::in(['active', 'inactive'])], 'permission_keys' => [$this->isMethod('POST') ? 'present' : 'sometimes', 'array', 'list', 'max:50'], 'permission_keys.*' => ['required', 'string', 'distinct:strict', Rule::in(array_keys(PermissionCatalog::all()))]];
    }
}
