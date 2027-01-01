<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Requests;

use App\Modules\IdentityAndOrganizations\Services\SettingsCatalog;
use Illuminate\Validation\Rule;

final class WatermarkPreferencesRequest extends AdministrationRequest
{
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:0'],
            'mode' => ['required', Rule::in(['text', 'logo'])],
            'text' => ['nullable', 'required_if:mode,text', 'string', 'max:160'],
            'font_style' => ['nullable', Rule::in(SettingsCatalog::WATERMARK_FONT_STYLES)],
            'position' => ['required', Rule::in(SettingsCatalog::WATERMARK_POSITIONS)],
            'size_percent' => ['required', 'integer', 'between:1,100'],
            'opacity_percent' => ['required', 'integer', 'between:1,100'],
            'color' => ['required', Rule::in(['white', 'dark'])],
        ];
    }
}
