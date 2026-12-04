<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\EstablishPasswordRules;
use App\Modules\IdentityAndOrganizations\Models\PlatformAdministrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ProvisionPlatformAdministrator
{
    public function __construct(private readonly PlatformAudit $audit) {}

    public function execute(string $name, string $email, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $confirmation): PlatformContext
    {
        abort_unless(config('platform.provisioning_enabled') === true, 403);
        if (! Schema::hasTable('platform_controls')) {
            throw new \RuntimeException('Platform schema is not available.');
        }
        $email = IdentityEmails::canonical($email);
        Validator::make(['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            ['name' => ['required', 'string', 'max:160'], 'email' => ['required', 'string', 'email:rfc', 'max:254'], 'password' => EstablishPasswordRules::rules()])->validate();

        return DB::transaction(function () use ($name, $email, $password) {
            $control = DB::table('platform_controls')->where('id', 1)->lockForUpdate()->firstOrFail();
            if ($control->bootstrap_completed || PlatformAdministrator::exists() || IdentityEmails::matching($email)->exists()) {
                throw ValidationException::withMessages(['bootstrap' => 'Initial provisioning is unavailable for this request.']);
            }
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
            $admin = new PlatformAdministrator;
            $admin->forceFill(['user_id' => $user->id, 'status' => 'active', 'provisioned_via' => 'interactive_operator'])->save();
            foreach (PlatformPermissionCatalog::all() as $permission) {
                DB::table('platform_admin_permissions')->insert(['administrator_id' => $admin->id, 'permission' => $permission]);
            }
            DB::table('platform_controls')->where('id', 1)->update(['bootstrap_completed' => true, 'updated_at' => now()]);
            $context = new PlatformContext($user->id, $admin->id);
            $this->audit->record($context, 'platform.administrator.provisioned', 'administrator', (string) $admin->id, authority: 'trusted_operator_bootstrap');

            return $context;
        });
    }
}
