<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Services\SettingsCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class NotificationPreferencesResource extends JsonResource
{
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode(200);
    }

    public function toArray(Request $request): array
    {
        $data = $this->resource->only(array_merge(SettingsCatalog::NOTIFICATION_TOPICS, ['quiet_hours_enabled', 'quiet_start', 'quiet_end', 'timezone']));
        foreach (SettingsCatalog::NOTIFICATION_TOPICS as $topic) {
            $data[$topic] ??= null;
        }
        foreach (['quiet_start', 'quiet_end'] as $field) {
            $data[$field] = isset($data[$field]) ? substr($data[$field], 0, 5) : null;
        }

        return array_merge(['revision' => $this->revision ?? 0, 'configured' => $this->resource->exists,
            'quiet_hours_enabled' => null, 'timezone' => null, 'delivery_available' => false, 'push_available' => false,
            'security_notices_configurable' => false], $data);
    }
}
