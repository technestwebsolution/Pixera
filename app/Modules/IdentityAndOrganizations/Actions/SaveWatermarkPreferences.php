<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyWatermarkSettings;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\AgencyLogos;
use App\Modules\IdentityAndOrganizations\Services\SettingsWrites;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class SaveWatermarkPreferences
{
    public function __construct(private readonly SettingsWrites $writes, private readonly AgencyAudit $audit, private readonly AgencyLogos $logos) {}

    public function execute(MemberContext $actor, array $input): AgencyWatermarkSettings
    {
        return $this->writes->agency($actor, function () use ($actor, $input): AgencyWatermarkSettings {
            if ($input['mode'] === 'logo') {
                $path = Agency::whereKey($actor->agencyReference)->value('logo_path');
                if (! $this->logos->safePath($actor->agencyReference, $path) || ! Storage::disk(config('identity.logo_disk'))->exists($path)) {
                    throw ValidationException::withMessages(['mode' => 'Upload an authorized studio logo before selecting logo mode.']);
                }
            }
            $record = AgencyWatermarkSettings::where('agency_id', $actor->agencyReference)->first();
            $this->writes->checkRevision($record, (int) $input['expected_revision']);
            $record ??= new AgencyWatermarkSettings;
            $record->forceFill(['agency_id' => $actor->agencyReference, 'revision' => ($record->revision ?? 0) + 1]);
            $attributes = Arr::except($input, 'expected_revision');
            if (! AgencyWatermarkSettings::supportsFontStyle()) {
                unset($attributes['font_style']);
            } elseif (($attributes['mode'] ?? null) === 'text' && empty($attributes['font_style'])) {
                $attributes['font_style'] = 'sans';
            }
            $record->fill($attributes)->save();
            $this->audit->record($actor, 'agency.watermark_preferences_updated', 'agency', $actor->agencyReference);

            return $record;
        });
    }
}
