<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Models\PlatformAdministrator;
use Illuminate\Support\Facades\DB;

final class PlatformAccess
{
    public function eligible(User $user): ?PlatformContext
    {
        if (config('platform.enabled') !== true || config('platform.identity_policy') !== 'verified_email'
            || $user->identity_status !== 'active' || $user->email_verified_at === null) {
            return null;
        }
        $admin = PlatformAdministrator::where('user_id', $user->id)->where('status', 'active')->whereNull('revoked_at')->first();

        return $admin === null ? null : new PlatformContext($user->id, $admin->id);
    }

    public function authorize(PlatformContext $context, string $permission): void
    {
        $user = User::find($context->principal);
        $fresh = $user === null ? null : $this->eligible($user);
        abort_unless($fresh?->administrator === $context->administrator && in_array($permission, PlatformPermissionCatalog::all(), true)
            && DB::table('platform_admin_permissions')->where('administrator_id', $context->administrator)->where('permission', $permission)->exists(), 403);
    }

    public function capabilities(PlatformContext $context): array
    {
        $user = User::find($context->principal);
        abort_unless($user !== null && $this->eligible($user)?->administrator === $context->administrator, 403);

        return array_values(array_intersect(PlatformPermissionCatalog::all(), DB::table('platform_admin_permissions')->where('administrator_id', $context->administrator)->pluck('permission')->all()));
    }

    public function mutate(PlatformContext $context, string $permission, \Closure $operation): mixed
    {
        return DB::transaction(function () use ($context, $permission, $operation) {
            DB::table('platform_controls')->where('id', 1)->lockForUpdate()->firstOrFail();
            PlatformAdministrator::whereKey($context->administrator)->lockForUpdate()->firstOrFail();
            $this->authorize($context, $permission);

            return $operation();
        });
    }
}
