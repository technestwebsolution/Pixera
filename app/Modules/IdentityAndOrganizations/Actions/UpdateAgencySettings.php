<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Services\AgencyAdministration;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;

final class UpdateAgencySettings
{
    public function __construct(private readonly AgencyAdministration $administration, private readonly AgencyAudit $audit) {}

    public function execute(MemberContext $actor, array $input): Agency
    {
        return $this->administration->mutate($actor, 'agency.settings.update', function () use ($actor, $input): Agency {
            $agency = Agency::whereKey($actor->agencyReference)->firstOrFail();
            $agency->fill($input)->save();
            $this->audit->record($actor, 'agency.settings_updated', 'agency', $agency->id, ['fields' => array_keys($input)]);

            return $agency;
        });
    }
}
