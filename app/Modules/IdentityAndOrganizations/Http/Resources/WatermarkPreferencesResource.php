<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\AgencyWatermarkSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AgencyWatermarkSettings */
final class WatermarkPreferencesResource extends JsonResource
{
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode(200);
    }

    public function toArray(Request $request): array
    {
        return ['revision' => $this->revision ?? 0, 'configured' => $this->resource->exists, 'mode' => $this->mode,
            'text' => $this->text, 'font_style' => $this->font_style ?? 'sans', 'position' => $this->position, 'size_percent' => $this->size_percent,
            'opacity_percent' => $this->opacity_percent, 'color' => $this->color,
            'delivery_enforcement_available' => false, 'guest_output_size_available' => false];
    }
}
