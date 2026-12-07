<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencySettings;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\SettingsWrites;
use Illuminate\Support\Arr;

final class SaveBrandPreferences
{
    public function __construct(private readonly SettingsWrites $writes, private readonly AgencyAudit $audit) {}

    public function execute(MemberContext $actor, array $input): AgencySettings
    {
        return $this->writes->agency($actor, function () use ($actor, $input): AgencySettings {
            $record = AgencySettings::where('agency_id', $actor->agencyReference)->first();
            $this->writes->checkRevision($record, (int) $input['expected_revision']);
            abort_if(array_key_exists('shift_start', $input) !== array_key_exists('shift_end', $input), 422, 'Provide both shift times.');
            $record ??= new AgencySettings;
            $record->forceFill(['agency_id' => $actor->agencyReference, 'revision' => ($record->revision ?? 0) + 1]);
            $changes = Arr::except($input, 'expected_revision');
            $record->fill($changes)->save();
            $this->audit->record($actor, 'agency.brand_preferences_updated', 'agency', $actor->agencyReference, ['fields' => array_keys($changes)]);

            return $record;
        });
    }
}
