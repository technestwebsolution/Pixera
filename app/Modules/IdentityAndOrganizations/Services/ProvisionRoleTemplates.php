<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\IdentityAndOrganizations\Models\Permission;
use Illuminate\Support\Facades\DB;

final class ProvisionRoleTemplates
{
    /** Does not overwrite a customized role; privilege upgrades require the explicit operator option. */
    public function execute(string $agency, bool $upgradeInitialAdministrator = false, ?int $actorPrincipal = null): AgencyRole
    {
        return DB::transaction(function () use ($agency, $upgradeInitialAdministrator, $actorPrincipal): AgencyRole {
            Agency::whereKey($agency)->lockForUpdate()->firstOrFail();
            foreach (PermissionCatalog::all() as $key => $description) {
                Permission::query()->upsert([['key' => $key, 'description' => $description]], ['key'], ['description']);
            }
            $administrator = null;
            foreach (['administrator' => 'Agency Admin', 'photographer' => 'Photographer', 'videographer' => 'Videographer', 'editor' => 'Editor'] as $template => $name) {
                $role = AgencyRole::where('agency_id', $agency)->where('template_key', $template)->first();
                if ($role === null && $template === 'administrator') {
                    $role = AgencyRole::where('agency_id', $agency)->where('is_initial_admin', true)->orderBy('id')->first();
                    if ($role !== null) {
                        $role->update(['template_key' => $template]);
                    }
                }
                if ($role === null) {
                    // A same-name custom role is preserved; it is never relabelled or upgraded silently.
                    $role = AgencyRole::where('agency_id', $agency)->where('name', $name)->first();
                    if ($role === null) {
                        $role = AgencyRole::create(['agency_id' => $agency, 'name' => $name, 'description' => 'Customizable '.$name.' template',
                            'status' => 'active', 'template_key' => $template, 'is_initial_admin' => $template === 'administrator']);
                        $keys = $template === 'administrator' ? array_keys(PermissionCatalog::all()) : [PermissionCatalog::VIEW_DASHBOARD];
                        $role->permissions()->attach(array_fill_keys($keys, ['agency_id' => $agency]));
                        IdentityAuditEvent::create(['agency_id' => $agency, 'actor_user_id' => $actorPrincipal, 'actor_kind' => $actorPrincipal === null ? 'system_operator' : 'user',
                            'event' => 'role.template_created', 'target_type' => 'role', 'target_reference' => $role->id, 'changes' => ['template' => $template]]);
                    }
                }
                if ($template === 'administrator') {
                    $administrator = $role;
                    if ($upgradeInitialAdministrator && $role->is_initial_admin) {
                        $before = $role->permissions()->pluck('key')->all();
                        $role->permissions()->syncWithoutDetaching(array_fill_keys(array_keys(PermissionCatalog::all()), ['agency_id' => $agency]));
                        $added = array_values(array_diff(array_keys(PermissionCatalog::all()), $before));
                        if ($added) {
                            IdentityAuditEvent::create(['agency_id' => $agency, 'actor_user_id' => $actorPrincipal, 'actor_kind' => $actorPrincipal === null ? 'system_operator' : 'user',
                                'event' => 'role.initial_admin_explicit_upgrade', 'target_type' => 'role', 'target_reference' => $role->id, 'changes' => ['added_permissions' => $added]]);
                        }
                    }
                }
            }

            return $administrator;
        });
    }
}
