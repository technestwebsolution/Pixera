<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Repositories;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Services\AgencyLogos;
use App\Modules\IdentityAndOrganizations\Services\PermissionCatalog;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentAgencyWorkspace implements AgencyWorkspace
{
    /** @return list<array{id: string, name: string, membership: string}> */
    public function eligibleAgencies(int $principal): array
    {
        $memberships = AgencyMembership::query()->with(['agency', 'roles'])->where('user_id', $principal)->where('status', 'active')
            ->whereHas('agency', fn ($query) => $query->where('status', 'active'))->when(config('identity.administration_enabled') === true, fn ($q) => $q->where('onboarding_status', 'ready')->whereHas('user', fn ($u) => $u->where('identity_status', 'active')))->get();
        $statuses = app(TenantStatus::class)->many($memberships->pluck('agency_id')->all());

        return $memberships->map(fn (AgencyMembership $membership): array => [
            'id' => $membership->agency_id,
            'name' => $membership->agency->name,
            ...(config('tenancy.enabled') ? ['tenant' => $statuses[$membership->agency_id] ?? ['status' => 'pending']] : []),
            'membership' => $membership->roles->where('agency_id', $membership->agency_id)->where('status', 'active')->pluck('name')->join(', ') ?: 'Agency member',
        ])->all();
    }

    public function allows(MemberContext $context, string $permission): bool
    {
        return $this->permissionQuery($context)->where('rp.permission_key', $permission)->exists();
    }

    public function isAdministrator(MemberContext $context): bool
    {
        $administration = config('identity.administration_enabled') === true;
        $hasAdminRole = DB::table('agency_memberships as m')
            ->join('agencies as a', 'a.id', '=', 'm.agency_id')
            ->when($administration, fn ($q) => $q->join('users as u', 'u.id', '=', 'm.user_id')->where('u.identity_status', 'active')->where('m.onboarding_status', 'ready'))
            ->join('agency_membership_roles as mr', function ($join): void {
                $join->on('mr.membership_id', '=', 'm.id')->on('mr.agency_id', '=', 'm.agency_id');
            })
            ->join('agency_roles as r', function ($join): void {
                $join->on('r.id', '=', 'mr.role_id')->on('r.agency_id', '=', 'm.agency_id');
            })
            ->where('m.id', $context->membershipReference)
            ->where('m.user_id', $context->principalReference)
            ->where('m.agency_id', $context->agencyReference)
            ->where('m.status', 'active')
            ->where('a.status', 'active')
            ->where('r.status', 'active')
            ->where(function ($q): void {
                $q->where('r.is_initial_admin', true)->orWhere('r.template_key', 'administrator');
            })
            ->exists();

        if ($hasAdminRole) {
            return ! $administration || $this->allows($context, 'agency.settings.update');
        }

        if (! $administration) {
            return false;
        }

        return array_diff(PermissionCatalog::critical(), $this->capabilities($context)) === [];
    }

    /** Fresh evidence for presentation only; mutation boundaries still authorize independently. */
    public function capabilities(MemberContext $context): array
    {
        $keys = $this->permissionQuery($context)->distinct()->pluck('rp.permission_key')->all();

        return array_values(array_intersect(array_keys(PermissionCatalog::all()), $keys));
    }

    private function permissionQuery(MemberContext $context): Builder
    {
        return DB::table('agency_memberships as m')
            ->join('agencies as a', 'a.id', '=', 'm.agency_id')
            ->when(config('identity.administration_enabled') === true, fn ($q) => $q->join('users as u', 'u.id', '=', 'm.user_id')->where('u.identity_status', 'active')->where('m.onboarding_status', 'ready'))
            ->join('agency_membership_roles as mr', function ($join) {
                $join->on('mr.membership_id', '=', 'm.id')->on('mr.agency_id', '=', 'm.agency_id');
            })
            ->join('agency_roles as r', function ($join) {
                $join->on('r.id', '=', 'mr.role_id')->on('r.agency_id', '=', 'm.agency_id');
            })
            ->join('agency_role_permissions as rp', function ($join) {
                $join->on('rp.role_id', '=', 'r.id')->on('rp.agency_id', '=', 'm.agency_id');
            })
            ->where('m.id', $context->membershipReference)->where('m.user_id', $context->principalReference)
            ->where('m.agency_id', $context->agencyReference)->where('m.status', 'active')->where('a.status', 'active')
            ->where('r.status', 'active');
    }

    public function dashboard(MemberContext $context): array
    {
        $administration = config('identity.administration_enabled') === true;
        $columns = ['id', 'name', 'created_at'];
        if ($administration) {
            $columns = [...$columns, 'timezone', 'logo_path'];
        }
        $membership = AgencyMembership::query()
            ->select(['id', 'agency_id', 'user_id', 'status'])
            ->with(['agency' => fn ($q) => $q->select($columns), 'roles' => fn ($q) => $q->select(['agency_roles.id', 'agency_roles.agency_id', 'agency_roles.name', 'agency_roles.status'])])
            ->where('id', $context->membershipReference)->where('agency_id', $context->agencyReference)->where('user_id', $context->principalReference)->where('status', 'active')
            ->whereHas('agency', fn ($q) => $q->where('status', 'active'))
            ->when($administration, fn ($q) => $q->where('onboarding_status', 'ready')->whereHas('user', fn ($u) => $u->where('identity_status', 'active')))
            ->firstOrFail();
        $capabilities = $administration ? $this->capabilities($context) : ['dashboard.view'];
        $agency = $membership->agency;

        return [
            ...(config('tenancy.enabled') ? ['tenant' => app(TenantStatus::class)->one($context->agencyReference)] : []),
            'bookings_enabled' => config('bookings.enabled') === true,
            'clients_enabled' => config('clients.enabled') === true,
            'tasks_enabled' => config('tasks.enabled') === true,
            'gallery_local_uploads_enabled' => config('media.local_uploads.enabled') === true && (! config('tenancy.enabled') || config('media.tenant_runtime_enabled') === true),
            'cashbook_enabled' => config('cashbook.enabled') === true,
            'payments_enabled' => config('payments.enabled') === true,
            'quotations_enabled' => config('quotations.enabled') === true,
            'workforce_enabled' => config('workforce.enabled') === true,
            'agency' => ['id' => $agency->id, 'name' => $agency->name, 'timezone' => $agency->timezone ?? 'UTC',
                'logo_url' => in_array('agency.settings.view', $capabilities, true) ? AgencyLogos::url($agency) : null],
            'roles' => $membership->roles->where('agency_id', $context->agencyReference)->where('status', 'active')->pluck('name')->values()->all(),
            'capabilities' => $capabilities,
            'onboarding' => ['studio_created' => $agency->exists && $agency->created_at !== null],
        ];
    }
}
