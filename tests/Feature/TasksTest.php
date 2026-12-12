<?php

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);
beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'tasks.enabled' => true]);
    Route::middleware(['api', 'web'])->prefix('api/v1/tasks')->group(app_path('Modules/Workforce/Routes/tasks-api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware('web')->group(app_path('Modules/Workforce/Routes/tasks-web.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic task owner', 'agency_name' => 'Synthetic task studio', 'email' => 'tasks@example.test', 'password' => 'synthetic-only-password']);
    $this->user = User::where('email', 'tasks@example.test')->firstOrFail();
    $this->user->forceFill(['email_verified_at' => now()])->save();
    $this->member = AgencyMembership::where('user_id', $this->user->id)->firstOrFail();
    $this->withoutVite();
    Storage::fake('local');
    $this->actingAs($this->user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->member->agency_id])->assertOk();
    $this->withHeader('X-Pixera-Agency', $this->member->agency_id);
});
function taskInput($test): array
{
    return ['request_key' => (string) Str::uuid(), 'title' => 'Synthetic editing task', 'description' => 'Synthetic completed photographs', 'priority' => 'normal', 'deadline' => '2027-01-01', 'assigned_membership_id' => $test->member->id];
}
it('persists idempotent tasks and rejects changed retries and invalid assignments', function () {
    $input = taskInput($this);
    $id = $this->postJson('/api/v1/tasks', $input)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/tasks', $input)->assertCreated()->assertJsonPath('data.id', $id);
    $this->postJson('/api/v1/tasks', array_replace($input, ['title' => 'Changed']))->assertConflict();
    $this->postJson('/api/v1/tasks', array_replace(taskInput($this), ['assigned_membership_id' => (string) Str::uuid()]))->assertNotFound();
    $this->getJson('/api/v1/tasks')->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/tasks/'.$id)->assertOk()->assertJsonPath('data.title', $input['title'])->assertJsonMissingPath('data.request_hash');
});
it('requires completed private photographs for each review round and retains approval history', function () {
    $id = $this->postJson('/api/v1/tasks', taskInput($this))->assertCreated()->json('data.id');
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'approve', 'expected_revision' => 1])->assertConflict();
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'start', 'expected_revision' => 1])->assertOk()->assertJsonPath('data.status', 'in_progress');
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'submit', 'expected_revision' => 1])->assertConflict();
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'submit', 'expected_revision' => 2])->assertUnprocessable();
    $this->postJson('/api/v1/tasks/'.$id.'/documents', ['expected_revision' => 2, 'file' => UploadedFile::fake()->image('synthetic.png')])->assertCreated();
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'submit', 'expected_revision' => 3])->assertOk();
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'request_revision', 'expected_revision' => 4, 'reason' => 'Synthetic review asks for revised photographs'])->assertOk();
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'submit', 'expected_revision' => 5])->assertUnprocessable();
    $this->postJson('/api/v1/tasks/'.$id.'/documents', ['expected_revision' => 5, 'file' => UploadedFile::fake()->image('revised.png')])->assertCreated();
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'submit', 'expected_revision' => 6])->assertOk();
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'approve', 'expected_revision' => 7])->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'start', 'expected_revision' => 8])->assertConflict();
    $data = $this->getJson('/api/v1/tasks/'.$id)->assertOk()->assertJsonPath('data.history.total', 8)->json('data');
    expect($data['documents'])->toHaveCount(2);
    $this->get('/api/v1/tasks/'.$id.'/documents/'.$data['documents'][0]['id'])->assertOk();
});
it('limits members to assigned tasks with fresh permission and stale revision checks', function () {
    $other = User::factory()->create();
    $member = AgencyMembership::create(['agency_id' => $this->member->agency_id, 'user_id' => $other->id, 'status' => 'active', 'onboarding_status' => 'ready']);
    $id = $this->postJson('/api/v1/tasks', array_replace(taskInput($this), ['assigned_membership_id' => $member->id]))->assertCreated()->json('data.id');
    DB::table('agency_role_permissions')->where('agency_id', $this->member->agency_id)->whereIn('permission_key', ['tasks.manage', 'tasks.review'])->delete();
    $this->getJson('/api/v1/tasks')->assertOk()->assertJsonPath('data.total', 0);
    $this->getJson('/api/v1/tasks/'.$id)->assertNotFound();
    $this->postJson('/api/v1/tasks/'.$id.'/transition', ['action' => 'start', 'expected_revision' => 1])->assertNotFound();
    $this->postJson('/api/v1/tasks', taskInput($this))->assertForbidden();
    $this->withHeader('X-Pixera-Agency', (string) Str::uuid())->getJson('/api/v1/tasks')->assertConflict();
});
it('mounts direct and refreshed Tasks routes and provides disabled availability without API access', function () {
    $this->get('/tasks')->assertOk();
    $this->get('/tasks')->assertOk();
    config(['tasks.enabled' => false]);
    $this->get('/tasks')->assertOk();
    $this->getJson('/api/v1/tasks')->assertNotFound();
});
