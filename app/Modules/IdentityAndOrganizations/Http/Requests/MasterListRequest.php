<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;


final class MasterListRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:0'],
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'required', 'string', 'max:100', 'regex:/\A[^\p{Cc}]+\z/u'],
            'sort_order' => ['sometimes', 'integer', 'between:0,1000000'],
            'archived' => ['sometimes', 'boolean'],
        ];
    }
}
