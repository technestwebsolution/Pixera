<?php

declare(strict_types=1);

namespace App\Modules\CRM\Http\Resources;

use App\Modules\CRM\Services\LeadMoney;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class LeadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = (array) $this->resource;
        $fields = array_intersect_key($row, array_flip([
            'client_id', 'id', 'name', 'phone', 'email', 'event_name', 'event_date', 'currency', 'source_id', 'source_name',
            'assigned_membership_id', 'assigned_name', 'stage', 'notes', 'outcome_reason', 'archived_at',
            'revision', 'created_at', 'updated_at', 'follow_date', 'follow_time', 'follow_id',
        ]));
        $fields['estimated_value'] = LeadMoney::decimal($row['value_minor'] ?? null, $row['currency'] ?? null);

        return $fields;
    }
}
