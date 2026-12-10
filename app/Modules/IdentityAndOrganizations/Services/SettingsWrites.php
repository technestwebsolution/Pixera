<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Serializes configuration changes; never grants membership or changes roles. */
final class SettingsWrites
{
    public function __construct(private readonly AgencyAdministration $administration) {}

    public function agency(MemberContext $actor, Closure $operation): mixed
    {
        abort_unless(config('identity.settings_configuration_enabled') === true, 404);

        return TenantDatabase::transaction(function () use ($actor, $operation) {
            Agency::whereKey($actor->agencyReference)->lockForUpdate()->firstOrFail();
            $this->administration->authorize($actor, 'agency.settings.update');

            return $operation();
        });
    }

    public function personal(MemberContext $actor, Closure $operation): mixed
    {
        abort_unless(config('identity.settings_configuration_enabled') === true, 404);

        return DB::transaction(function () use ($actor, $operation) {
            $agency = Agency::whereKey($actor->agencyReference)->lockForUpdate()->firstOrFail();
            $user = User::whereKey($actor->principalReference)->lockForUpdate()->firstOrFail();
            $eligible = AgencyMembership::whereKey($actor->membershipReference)->where('agency_id', $agency->id)
                ->where('user_id', $user->id)->where('status', 'active')->where('onboarding_status', 'ready')->exists();
            abort_unless($eligible && $agency->status === 'active' && MemberSessions::eligible($user), 403);

            return $operation();
        });
    }

    public function checkRevision(?Model $record, int $expected): void
    {
        abort_unless(($record?->getAttribute('revision') ?? 0) === $expected, 409);
    }
}
