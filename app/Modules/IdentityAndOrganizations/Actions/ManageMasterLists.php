<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\MasterListItem;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\SettingsCatalog;
use App\Modules\IdentityAndOrganizations\Services\SettingsWrites;
use Illuminate\Validation\ValidationException;

final class ManageMasterLists
{
    public function __construct(private readonly SettingsWrites $writes, private readonly AgencyAudit $audit) {}

    public function save(MemberContext $actor, string $category, array $input, ?string $id = null): MasterListItem
    {
        abort_unless(in_array($category, SettingsCatalog::LIST_CATEGORIES, true), 404);

        return $this->writes->agency($actor, function () use ($actor, $category, $input, $id): MasterListItem {
            $scope = MasterListItem::where('agency_id', $actor->agencyReference)->where('category', $category);
            $record = $id === null ? null : (clone $scope)->whereKey($id)->firstOrFail();
            $this->writes->checkRevision($record, (int) $input['expected_revision']);
            $record ??= new MasterListItem;
            if (isset($input['name'])) {
                $name = trim(preg_replace('/[\p{Z}\s]+/u', ' ', $input['name']));
                $normalized = mb_strtolower($name);
                if ((clone $scope)->where('normalized_name', $normalized)->when($record->exists, fn ($q) => $q->where('id', '!=', $record->id))->exists()) {
                    throw ValidationException::withMessages(['name' => 'This list already contains that name, including archived items.']);
                }
                $record->forceFill(['name' => $name, 'normalized_name' => $normalized]);
            }
            if (array_key_exists('archived', $input)) {
                $record->archived_at = $input['archived'] ? ($record->archived_at ?? now()) : null;
            }
            $record->forceFill(['agency_id' => $actor->agencyReference, 'category' => $category,
                'revision' => ($record->revision ?? 0) + 1, 'sort_order' => $input['sort_order'] ?? $record->sort_order ?? 0])->save();
            $this->audit->record($actor, 'agency.master_item_saved', 'master_item', $record->id, ['category' => $category, 'archived' => $record->archived_at !== null]);

            return $record;
        });
    }
}
