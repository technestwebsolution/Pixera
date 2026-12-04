<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;


final class MasterListQueryRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['search' => ['sometimes', 'nullable', 'string', 'max:100'], 'archived' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']];
    }
}
