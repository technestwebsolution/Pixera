<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

final class LeadDirectory
{
    public function profile(MemberContext $actor, bool $lock = false): array
    {
        return (array) DB::table('agencies')->where('id', $actor->agencyReference)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first(['timezone', 'currency']);
    }

    public function source(MemberContext $actor, string $id): string
    {
        $name = config('identity.settings_configuration_enabled')
            ? DB::table('agency_master_items')->where('agency_id', $actor->agencyReference)->where('id', $id)
                ->where('category', 'lead_sources')->whereNull('archived_at')->value('name') : null;
        if ($name === null) {
            throw ValidationException::withMessages(['source_id' => 'Select an active lead source from this agency.']);
        }

        return $name;
    }

    public function member(MemberContext $actor, string $id): string
    {
        $name = $this->members($actor)->where('m.id', $id)->value('u.name');
        if ($name === null) {
            throw ValidationException::withMessages(['assigned_membership_id' => 'Select an eligible active member from this agency.']);
        }

        return $name;
    }

    private function members(MemberContext $actor): Builder
    {
        return DB::table('agency_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.agency_id', $actor->agencyReference)->where('m.status', 'active')
            ->where('m.onboarding_status', 'ready')->where('u.identity_status', 'active');
    }

    public function options(MemberContext $actor, int $page): array
    {
        return [
            'profile' => $this->profile($actor), 'currencies' => AgencyPreferences::CURRENCIES,
            'sources' => config('identity.settings_configuration_enabled')
                ? DB::table('agency_master_items')->where('agency_id', $actor->agencyReference)->where('category', 'lead_sources')
                    ->whereNull('archived_at')->orderBy('name')->orderBy('id')->paginate(50, ['id', 'name'], 'lookup_page', $page)->toArray() : null,
            'members' => $this->members($actor)->orderBy('u.name')->orderBy('m.id')->paginate(50, ['m.id', 'u.name'], 'lookup_page', $page)->toArray(),
        ];
    }

    public function actorName(MemberContext $actor): string
    {
        return DB::table('users')->where('id', $actor->principalReference)->value('name');
    }
}
