<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\MasterListItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MasterListItem */
final class MasterListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'category' => $this->category, 'name' => $this->name,
            'sort_order' => $this->sort_order, 'archived' => $this->archived_at !== null, 'revision' => $this->revision];
    }
}
