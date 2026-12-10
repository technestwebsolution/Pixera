<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Database\Query\Builder;

final class WorkforceDirectory
{
    public function lockAgency(MemberContext $actor): object
    {
        $agency = DB::table('agencies')->where('id', $actor->agencyReference)->lockForUpdate()->first(['id', 'timezone']);
        if ($agency === null) {
            abort(403);
        }

        return $agency;
    }

    public function timezone(MemberContext $actor): string
    {
        return DB::table('agencies')->where('id', $actor->agencyReference)->value('timezone') ?? 'UTC';
    }

    public function people(MemberContext $actor): Builder
    {
        return DB::table('agency_memberships as members')
            ->join('users as people', 'people.id', '=', 'members.user_id')
            ->where('members.agency_id', $actor->agencyReference);
    }

    /** @param iterable<string> $memberships @return array<string,string> */
    public function names(MemberContext $actor, iterable $memberships): array
    {
        $ids = collect($memberships)->unique()->values()->all();

        return $ids === [] ? [] : $this->people($actor)->whereIn('members.id', $ids)->pluck('people.name', 'members.id')->all();
    }

    public function preferences(MemberContext $actor): ?object
    {
        if (! config('identity.settings_configuration_enabled')) {
            return null;
        }

        return DB::table('agency_settings')->where('agency_id', $actor->agencyReference)
            ->first(['shift_start', 'shift_end', 'office_location']);
    }

    public function leaveTypes(MemberContext $actor): Builder
    {
        return DB::table('agency_master_items')->where('agency_id', $actor->agencyReference)
            ->where('category', 'leave_types')->whereNull('archived_at');
    }

    /** Resolve a configured classification without exporting private settings. */
    public function masterItem(MemberContext $actor, string $category, string $name): void
    {
        abort_unless(config('identity.settings_configuration_enabled'), 422, 'Studio lists must be configured first.');
        abort_unless(DB::table('agency_master_items')->where('agency_id', $actor->agencyReference)->where('category', $category)->where('name', $name)->whereNull('archived_at')->exists(), 422, 'Select an active studio classification.');
    }

    public function bookingLists(MemberContext $actor): array
    {
        if (! config('identity.settings_configuration_enabled')) {
            return ['crew_roles' => [], 'deliverable_types' => []];
        }
        $rows = DB::table('agency_master_items')->where('agency_id', $actor->agencyReference)->whereIn('category', ['crew_roles', 'deliverable_types'])->whereNull('archived_at')->orderBy('sort_order')->orderBy('id')->limit(200)->get(['id', 'name', 'category'])->groupBy('category');

        return ['crew_roles' => $rows->get('crew_roles', collect())->all(), 'deliverable_types' => $rows->get('deliverable_types', collect())->all()];
    }

    public function showDeliverableDeadlines(MemberContext $actor): bool
    {
        if (! config('identity.settings_configuration_enabled')) {
            return true;
        }
        $value = DB::table('agency_settings')->where('agency_id', $actor->agencyReference)->value('show_deliverable_deadlines');

        return $value === null || (bool) $value;
    }
}
