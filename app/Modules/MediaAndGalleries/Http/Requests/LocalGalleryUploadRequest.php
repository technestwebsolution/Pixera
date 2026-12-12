<?php

namespace App\Modules\MediaAndGalleries\Http\Requests;

use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationRequest;

final class LocalGalleryUploadRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return ['request_key' => ['required', 'uuid'], 'file' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:10240']];
    }
}
