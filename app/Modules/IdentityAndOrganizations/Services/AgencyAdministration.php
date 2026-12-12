<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AgencyAdministration
{
    public function __construct(private readonly AgencyWorkspace $workspace) {}

    public function authorize(MemberContext $actor, string $permission): void
    {
        abort_unless($this->workspace->allows($actor, $permission), 403, 'Access is not permitted.');
    }

    /** Serialize every role, membership and invitation mutation for one agency with the same row lock. */
    public function mutate(MemberContext $actor, string $permission, \Closure $operation): mixed
    {
        return DB::transaction(function () use ($actor, $permission, $operation) {
            Agency::whereKey($actor->agencyReference)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $permission);
            $result = $operation();
            $this->assertAdministrator($actor->agencyReference);

            return $result;
        });
    }

    /** @return list<string> */
    public function capabilities(MemberContext $actor): array
    {
        return array_values(array_filter(array_keys(PermissionCatalog::all()), fn ($key) => $this->workspace->allows($actor, $key)));
    }

    public function assertAdministrator(string $agency): void
    {
        $members = AgencyMembership::query()->with('user')->where('agency_id', $agency)->where('status', 'active')->where('onboarding_status', 'ready')->get();
        foreach ($members as $member) {
            if ($member->user === null || ! MemberSessions::eligible($member->user)) {
                continue;
            }
            $context = new MemberContext($member->user_id, $agency, $member->id);
            if (array_diff(PermissionCatalog::critical(), $this->capabilities($context)) === []) {
                return;
            }
        }
        throw ValidationException::withMessages(['administration' => 'This change would remove the last active administrator.']);
    }

    /** @return list<AgencyRole> */
    public function assignableRoles(MemberContext $actor, array $ids, bool $allowEmpty = false): array
    {
        $this->authorize($actor, 'roles.assign');
        if (($ids === [] && ! $allowEmpty) || count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['role_ids' => 'Select distinct active agency roles.']);
        }
        $roles = AgencyRole::with('permissions')->where('agency_id', $actor->agencyReference)->where('status', 'active')->whereIn('id', $ids)->get();
        if ($roles->count() !== count($ids)) {
            throw ValidationException::withMessages(['role_ids' => 'Select active roles from this agency.']);
        }
        $allowed = $this->capabilities($actor);
        foreach ($roles as $role) {
            if (array_diff($role->permissions->pluck('key')->all(), $allowed)) {
                abort(403, 'You may not delegate capabilities you do not hold.');
            }
        }

        return $roles->all();
    }

    public function validatePermissions(MemberContext $actor, array $keys): void
    {
        if (array_diff($keys, array_keys(PermissionCatalog::all()))) {
            throw ValidationException::withMessages(['permission_keys' => 'Unsupported permission identifiers.']);
        }
        if (array_diff($keys, $this->capabilities($actor))) {
            abort(403, 'You may not delegate capabilities you do not hold.');
        }
    }
}
