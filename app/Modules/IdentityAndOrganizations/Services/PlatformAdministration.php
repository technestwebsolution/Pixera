<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use Illuminate\Support\Facades\DB;

final class PlatformAdministration
{
    public function __construct(private readonly PlatformAccess $access, private readonly PlatformAudit $audit) {}

    public function profile(PlatformContext $actor, string $agency, array $input): Agency
    {
        return $this->access->mutate($actor, 'platform.agencies.update', function () use ($actor, $agency, $input) {
            $row = Agency::whereKey($agency)->lockForUpdate()->firstOrFail();
            $row->fill(array_intersect_key($input, array_flip(AgencyPreferences::FIELDS)))->save();
            $this->audit->record($actor, 'platform.agency.updated', 'agency', $agency, $agency, ['fields' => array_keys($input)]);

            return $row;
        });
    }

    public function status(PlatformContext $actor, string $agency, bool $active, string $reason): Agency
    {
        return $this->access->mutate($actor, $active ? 'platform.agencies.reactivate' : 'platform.agencies.suspend', function () use ($actor, $agency, $active, $reason) {
            $row = Agency::whereKey($agency)->lockForUpdate()->firstOrFail();
            $before = $row->status;
            $row->status = $active ? 'active' : 'suspended';
            $row->save();
            $this->audit->record($actor, $active ? 'platform.agency.reactivated' : 'platform.agency.suspended', 'agency', $agency, $agency,
                ['previous' => $before, 'status' => $row->status, 'reason' => $reason]);

            return $row;
        });
    }

    public function settings(PlatformContext $actor): array
    {
        $this->access->authorize($actor, 'platform.settings.view');

        return (array) DB::table('platform_controls')->select(['display_name', 'support_email', 'support_phone', 'default_timezone', 'default_currency'])->where('id', 1)->firstOrFail();
    }

    public function saveSettings(PlatformContext $actor, array $input): void
    {
        $this->access->mutate($actor, 'platform.settings.update', function () use ($actor, $input) {
            DB::table('platform_controls')->where('id', 1)->update(array_intersect_key($input, array_flip(['display_name', 'support_email', 'support_phone', 'default_timezone', 'default_currency'])) + ['updated_at' => now()]);
            $this->audit->record($actor, 'platform.settings.updated', 'settings', '1', null, ['fields' => array_keys($input)]);
        });
    }
}
