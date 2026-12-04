<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Services\AgencyAdministration;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageAgencyRoles
{
    public function __construct(private readonly AgencyAdministration $administration, private readonly AgencyAudit $audit) {}

    public function save(MemberContext $actor, array $input, ?string $id = null): AgencyRole
    {
        return $this->administration->mutate($actor, $id === null ? 'roles.create' : 'roles.update', function () use ($actor, $input, $id): AgencyRole {
            $role = $id === null ? new AgencyRole(['agency_id' => $actor->agencyReference, 'is_initial_admin' => false])
                : AgencyRole::where('agency_id', $actor->agencyReference)->whereKey($id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('name', $input) && AgencyRole::where('agency_id', $actor->agencyReference)->where('name', $input['name'])->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['name' => 'A role with this name already exists in the agency.']);
            }
            $keys = $input['permission_keys'] ?? null;
            if ($keys === null && ($input['status'] ?? null) === 'active' && $role->status !== 'active') {
                $keys = $role->permissions()->pluck('key')->all();
            }
            if ($keys !== null) {
                $this->administration->validatePermissions($actor, $keys);
            }
            $role->fill(array_intersect_key($input, array_flip(['name', 'description', 'status'])));
            if ($id === null) {
                $role->status = 'active';
            }
            $role->save();
            if ($keys !== null) {
                $role->permissions()->sync(array_fill_keys($keys, ['agency_id' => $actor->agencyReference]));
            }
            $this->audit->record($actor, $id === null ? 'role.created' : 'role.updated', 'role', $role->id, ['fields' => array_keys($input)]);

            return $role->load('permissions');
        });
    }

    public function delete(MemberContext $actor, string $id): void
    {
        $this->administration->mutate($actor, 'roles.delete', function () use ($actor, $id): void {
            $role = AgencyRole::where('agency_id', $actor->agencyReference)->whereKey($id)->lockForUpdate()->firstOrFail();
            if (DB::table('agency_membership_roles')->where('role_id', $id)->exists() || DB::table('agency_invitation_roles')->where('role_id', $id)->exists()) {
                throw ValidationException::withMessages(['role' => 'Assigned or historically referenced roles cannot be deleted.']);
            }
            $role->permissions()->detach();
            $role->delete();
            $this->audit->record($actor, 'role.deleted', 'role', $id);
        });
    }
}
