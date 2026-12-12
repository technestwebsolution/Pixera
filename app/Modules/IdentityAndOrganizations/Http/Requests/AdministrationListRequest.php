<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use Illuminate\Validation\Rule;

final class AdministrationListRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['search' => ['sometimes', 'nullable', 'string', 'max:160'], 'status' => ['sometimes', 'nullable', Rule::in(['active', 'suspended', 'removed', 'pending', 'accepted', 'revoked', 'expired'])], 'role_id' => ['sometimes', 'nullable', 'uuid'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
    }
}
