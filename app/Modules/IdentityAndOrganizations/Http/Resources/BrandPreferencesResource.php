<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\AgencySettings;
use App\Modules\IdentityAndOrganizations\Services\AgencyCovers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AgencySettings */
final class BrandPreferencesResource extends JsonResource
{
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode(200);
    }

    public function toArray(Request $request): array
    {
        return ['agency_id' => $this->agency_id, 'revision' => $this->revision ?? 0, 'configured' => $this->resource->exists,
            'whatsapp_phone' => $this->whatsapp_phone, 'instagram_username' => $this->instagram_username,
            'client_brand_color' => $this->client_brand_color, 'short_description' => $this->short_description,
            'about_us' => $this->about_us, 'show_deliverable_deadlines' => $this->show_deliverable_deadlines,
            'cover_url' => AgencyCovers::url($this->resource), 'public_page_url' => null,
            'publication_available' => false, 'deliverable_enforcement_available' => false,
            ...(config('workforce.enabled') ? [
                'shift_start' => $this->shift_start, 'shift_end' => $this->shift_end, 'office_location' => $this->office_location,
            ] : [])];
    }
}
