<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true]);
    $this->withoutVite();
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
});

function dashboardStudio(string $email): array
{
    app(RegisterAgency::class)->execute(['full_name' => 'Synthetic Studio Admin', 'agency_name' => 'Synthetic Selected Studio', 'email' => $email, 'password' => 'synthetic-long-password']);
    $user = User::where('email', $email)->firstOrFail();
    $user->forceFill(['email_verified_at' => now()])->save();

    return [$user, AgencyMembership::where('user_id', $user->id)->firstOrFail()];
}

test('dashboard returns actual selected branding timezone roles and persisted setup facts only', function () {
    [$user,$member] = dashboardStudio('dashboard@example.test');
    $member->agency->forceFill(['name' => 'A Very Long Real Fixture Studio Name', 'timezone' => 'Asia/Kolkata', 'logo_path' => 'agencies/'.$member->agency_id.'/logos/fixture.png'])->save();
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $member->agency_id])->assertOk();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });
    $response = $this->getJson('/api/v1/dashboard')->assertOk()
        ->assertJsonPath('data.agency.name', 'A Very Long Real Fixture Studio Name')
        ->assertJsonPath('data.agency.timezone', 'Asia/Kolkata')
        ->assertJsonPath('data.roles.0', 'Agency Admin')
        ->assertJsonPath('data.onboarding.studio_created', true)
        ->assertJsonMissingPath('data.agency.logo_path')
        ->assertJsonMissingPath('data.revenue')->assertJsonMissingPath('data.clients');
    $url = $response->json('data.agency.logo_url');
    expect(str_contains($url, 'agency='.$member->agency_id))->toBeTrue();
    expect($url)->toStartWith('/api/v1/agency/logo?');
    $permissionQueries = array_filter($queries, fn ($sql) => str_contains($sql, 'agency_role_permissions'));
    expect(count($permissionQueries))->toBeLessThanOrEqual(2);
});

test('dashboard-only members get no private logo reference or settings authority', function () {
    [$owner,$admin] = dashboardStudio('logo-owner@example.test');
    $admin->agency->forceFill(['logo_path' => 'agencies/'.$admin->agency_id.'/logos/private.png'])->save();
    $user = User::factory()->create();
    $member = AgencyMembership::create(['agency_id' => $admin->agency_id, 'user_id' => $user->id, 'status' => 'active', 'onboarding_status' => 'ready']);
    $role = AgencyRole::where('agency_id', $admin->agency_id)->where('template_key', 'photographer')->firstOrFail();
    $member->roles()->attach($role->id, ['agency_id' => $admin->agency_id]);
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $admin->agency_id])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.agency.logo_url', null)->assertJsonPath('data.capabilities', ['dashboard.view'])->assertJsonPath('data.roles', ['Photographer']);
    $this->getJson('/api/v1/agency/logo?agency='.$admin->agency_id)->assertForbidden();
});

test('stale private logo requests cannot resolve to another selected agency', function () {
    Storage::fake('local');
    [$user,$first] = dashboardStudio('first-logo@example.test');
    [$other,$second] = dashboardStudio('second-logo@example.test');
    $secondMember = AgencyMembership::create(['agency_id' => $second->agency_id, 'user_id' => $user->id, 'status' => 'active', 'onboarding_status' => 'ready']);
    $secondMember->roles()->attach($second->roles()->firstOrFail()->id, ['agency_id' => $second->agency_id]);
    $first->agency->forceFill(['logo_path' => 'agencies/'.$first->agency_id.'/logos/first.png'])->save();
    $second->agency->forceFill(['logo_path' => 'agencies/'.$second->agency_id.'/logos/second.png'])->save();
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $first->agency_id])->assertOk();
    $old = $this->getJson('/api/v1/dashboard')->json('data.agency.logo_url');
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $second->agency_id])->assertOk();
    $this->get($old)->assertNotFound();
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.agency.id', $second->agency_id)->assertJsonPath('data.roles.0', 'Agency Admin');
});

test('workspace refresh returns updated profile and missing-logo facts without extra dashboard calls', function () {
    [$user,$member] = dashboardStudio('updated-brand@example.test');
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $member->agency_id])->assertOk();
    $this->withHeader('X-Pixera-Agency', $member->agency_id)->patchJson('/api/v1/agency/settings', ['name' => 'Updated Actual Studio', 'timezone' => 'Europe/London'])->assertOk();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.workspace.agency.name', 'Updated Actual Studio')->assertJsonPath('data.workspace.agency.timezone', 'Europe/London')->assertJsonPath('data.workspace.agency.logo_url', null);
});

test('revoked or foreign contexts cannot obtain dashboard branding', function () {
    [$user,$member] = dashboardStudio('revoked-brand@example.test');
    [$other,$foreign] = dashboardStudio('foreign-brand@example.test');
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $foreign->agency_id])->assertForbidden();
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $member->agency_id])->assertOk();
    $member->update(['status' => 'suspended']);
    $this->getJson('/api/v1/dashboard')->assertForbidden();
});

test('additional roles do not multiply dashboard permission queries', function () {
    [$user,$member] = dashboardStudio('query-budget@example.test');
    for ($i = 0; $i < 4; $i++) {
        $role = AgencyRole::create(['agency_id' => $member->agency_id, 'name' => 'Extra fixture '.$i, 'status' => 'active']);
        $role->permissions()->attach('dashboard.view', ['agency_id' => $member->agency_id]);
        $member->roles()->attach($role->id, ['agency_id' => $member->agency_id]);
    }
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $member->agency_id])->assertOk();
    $permissionQueries = 0;
    DB::listen(function ($q) use (&$permissionQueries) {
        if (str_contains($q->sql, 'agency_role_permissions')) {
            $permissionQueries++;
        }
    });
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonCount(5, 'data.roles');
    expect($permissionQueries)->toBeLessThanOrEqual(2);
});
