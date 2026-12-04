<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;


final class CoverPhotoRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['expected_revision' => ['required', 'integer', 'min:0'],
            'cover' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'file', 'image', 'mimes:jpg,jpeg,png,webp',
                'extensions:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=1,min_height=1,max_width=4096,max_height=4096']];
    }
}
