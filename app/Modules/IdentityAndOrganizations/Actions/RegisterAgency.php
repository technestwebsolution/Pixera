<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Jobs\ProvisionTenantDatabase;
use App\Models\User;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\IdentityAndOrganizations\Models\Permission;
use App\Modules\IdentityAndOrganizations\Services\IdentityEmails;
use App\Modules\IdentityAndOrganizations\Services\PermissionCatalog;
use App\Modules\IdentityAndOrganizations\Services\ProvisionRoleTemplates;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegisterAgency
{
    public function __construct(private readonly ProvisionRoleTemplates $templates = new ProvisionRoleTemplates) {}

    /** @param array{full_name: string, agency_name: string, email: string, password: string, phone?: ?string} $input */
    public function execute(#[\SensitiveParameter] array $input): void
    {
        $input['email'] = IdentityEmails::canonical($input['email']);
        DB::transaction(function () use ($input): void {
            if (IdentityEmails::matching($input['email'])->exists()) {
                throw ValidationException::withMessages(['email' => 'Registration could not be completed with these details.']);
            }
            $user = User::create(['name' => $input['full_name'], 'email' => $input['email'], 'password' => $input['password']]);
            $defaults = config('platform.enabled') === true ? (array) DB::table('platform_controls')->where('id', 1)->firstOrFail(['default_timezone', 'default_currency']) : [];
            $agency = Agency::create(['name' => $input['agency_name'], 'contact_email' => $input['email'], 'phone' => $input['phone'] ?? null, 'status' => 'active'] + ($defaults === [] ? [] : ['timezone' => $defaults['default_timezone'], 'currency' => $defaults['default_currency']]));
            $membership = AgencyMembership::create(['agency_id' => $agency->id, 'user_id' => $user->id, 'status' => 'active']);
            if (config('identity.administration_enabled') === true) {
                $role = $this->templates->execute($agency->id, false, $user->id);
            } else {
                $role = AgencyRole::create(['agency_id' => $agency->id, 'name' => 'Agency Admin', 'description' => 'Initial agency administrator', 'status' => 'active', 'is_initial_admin' => true]);
                foreach ([PermissionCatalog::VIEW_DASHBOARD => 'View agency dashboard'] as $key => $description) {
                    Permission::query()->upsert([['key' => $key, 'description' => $description]], ['key'], ['description']);
                    $role->permissions()->attach($key, ['agency_id' => $agency->id]);
                }
            }
            $membership->roles()->attach($role->id, ['agency_id' => $agency->id]);
            if (config('tenancy.enabled')) {
                $tenant = app(TenantProvisioning::class)->reserve($agency->id);
                DB::afterCommit(function () use ($tenant): void {
                    try {
                        ProvisionTenantDatabase::dispatch($tenant);
                    } catch (\Throwable) {
                        logger()->warning('Tenant provisioning remains durably pending; the restricted worker will recover it.');
                    }
                });
            }
            IdentityAuditEvent::create(['agency_id' => $agency->id, 'actor_user_id' => $user->id, 'event' => 'agency.registered']);
        });
    }
}
