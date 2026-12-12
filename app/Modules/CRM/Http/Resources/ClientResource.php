<?php

namespace App\Modules\CRM\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ClientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_intersect_key((array) $this->resource, array_flip(['id', 'name', 'phone', 'email', 'city', 'notes', 'archived_at', 'revision', 'created_at', 'updated_at']));
    }
}
