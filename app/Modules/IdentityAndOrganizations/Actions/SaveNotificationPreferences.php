<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\PersonalNotificationPreference;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\SettingsWrites;
use Illuminate\Support\Arr;

final class SaveNotificationPreferences
{
    public function __construct(private readonly SettingsWrites $writes, private readonly AgencyAudit $audit) {}

    public function execute(MemberContext $actor, array $input): PersonalNotificationPreference
    {
        return $this->writes->personal($actor, function () use ($actor, $input): PersonalNotificationPreference {
            $record = PersonalNotificationPreference::where('user_id', $actor->principalReference)->first();
            $this->writes->checkRevision($record, (int) $input['expected_revision']);
            $record ??= new PersonalNotificationPreference;
            $record->forceFill(['user_id' => $actor->principalReference, 'revision' => ($record->revision ?? 0) + 1]);
            $record->fill(Arr::except($input, 'expected_revision'))->save();
            $this->audit->record($actor, 'user.notification_preferences_updated', 'user', (string) $actor->principalReference);

            return $record;
        });
    }
}
