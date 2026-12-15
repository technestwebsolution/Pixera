<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

test('demo local verification capture only runs in demo environment with explicit approval and localhost origin', function () {
    Storage::fake('local');
    config([
        'app.url' => 'http://127.0.0.1:8010',
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'identity.lifecycle_enabled' => true,
        'identity.email_link_proof_approved' => true,
        'identity.demo_local_verification_enabled' => true,
        'identity.smtp_sending_enabled' => false,
        'identity.delivery_mode' => 'simulated',
        'identity.allow_unverified_local' => false,
    ]);

    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));

    $password = 'synthetic-demo-studio-password';

    // Non-demo ('testing') environment must NOT bypass simulated proof restriction.
    $this->postJson('/api/v1/auth/register', [
        'full_name' => 'Synthetic Testing Owner',
        'phone' => '+1 202 555 0144',
        'agency_name' => 'Synthetic Testing Studio',
        'email' => 'testing-gate@example.test',
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertCreated();
    expect(Storage::disk('local')->exists('demo-state/local-outbox.json'))->toBeFalse();

    // Inside explicit demo environment with localhost origin, registration captures a signed verification link.
    $this->app->detectEnvironment(fn (): string => 'demo');
    try {
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $csrfHeaders = ['X-CSRF-TOKEN' => csrf_token()];

        $this->withHeaders($csrfHeaders)->postJson('/api/v1/auth/register', [
            'full_name' => 'Synthetic Demo Owner',
            'phone' => '+1 202 555 0144',
            'agency_name' => 'Synthetic Demo Registration Studio',
            'email' => 'demo-register@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertCreated();

        $outbox = json_decode((string) Storage::disk('local')->get('demo-state/local-outbox.json'), true, flags: JSON_THROW_ON_ERROR);
        expect($outbox)->toHaveCount(1)
            ->and($outbox[0]['email'])->toBe('demo-register@example.test')
            ->and($outbox[0]['verify_url'])->toStartWith('http://127.0.0.1:8010/verify-email#');

        // Unverified login remains strictly blocked even in demo mode.
        $this->withHeaders($csrfHeaders)->postJson('/api/v1/auth/session', [
            'email' => 'demo-register@example.test',
            'password' => $password,
        ])->assertUnauthorized();

        $fragment = (string) parse_url($outbox[0]['verify_url'], PHP_URL_FRAGMENT);
        parse_str($fragment, $parsed);
        $verificationPath = (string) ($parsed['verification'] ?? '');
        expect($verificationPath)->toStartWith('/verify-email/');

        $this->withHeaders($csrfHeaders)->postJson('/api/v1/auth/email/verify', [
            'verification_url' => $verificationPath,
        ])->assertOk();

        $user = User::query()->where('email', 'demo-register@example.test')->firstOrFail();
        expect($user->email_verified_at)->not->toBeNull();

        $this->withHeaders($csrfHeaders)->postJson('/api/v1/auth/session', [
            'email' => 'demo-register@example.test',
            'password' => $password,
        ])->assertOk();

        $agencies = $this->getJson('/api/v1/agencies')->assertOk()->json('data');
        expect($agencies)->toHaveCount(1);

        $this->withHeaders(['X-CSRF-TOKEN' => csrf_token()])->putJson('/api/v1/auth/agency-context', ['agency_id' => $agencies[0]['id']])->assertOk();
        $this->withHeaders(['X-Pixera-Agency' => $agencies[0]['id']])
            ->getJson('/api/v1/dashboard')
            ->assertOk();
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});

test('local verification capture activates only in local environment on loopback origins while keeping verification mandatory', function () {
    Storage::fake('local');
    config([
        'app.url' => 'http://127.0.0.1:8000',
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'identity.lifecycle_enabled' => true,
        'identity.email_link_proof_approved' => true,
        'identity.local_verification_capture_enabled' => true,
        'identity.smtp_sending_enabled' => false,
        'identity.delivery_mode' => 'simulated',
        'identity.allow_unverified_local' => false,
    ]);

    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));

    $password = 'synthetic-local-studio-password';

    $this->app->detectEnvironment(fn (): string => 'local');
    try {
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $csrfHeaders = ['X-CSRF-TOKEN' => csrf_token()];

        $this->withHeaders($csrfHeaders)->postJson('/api/v1/auth/register', [
            'full_name' => 'Synthetic Local Owner',
            'phone' => '+1 202 555 0144',
            'agency_name' => 'Synthetic Local Studio',
            'email' => 'local-register@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertCreated();

        $outbox = json_decode((string) Storage::disk('local')->get('local-state/local-outbox.json'), true, flags: JSON_THROW_ON_ERROR);
        expect($outbox)->toHaveCount(1)
            ->and($outbox[0]['email'])->toBe('local-register@example.test')
            ->and($outbox[0]['verify_url'])->toStartWith('http://127.0.0.1:8000/verify-email#');

        $this->withHeaders($csrfHeaders)->postJson('/api/v1/auth/session', [
            'email' => 'local-register@example.test',
            'password' => $password,
        ])->assertUnauthorized();

        $fragment = (string) parse_url($outbox[0]['verify_url'], PHP_URL_FRAGMENT);
        parse_str($fragment, $parsed);
        $verificationPath = (string) ($parsed['verification'] ?? '');

        $this->withHeaders($csrfHeaders)->postJson('/api/v1/auth/email/verify', [
            'verification_url' => $verificationPath,
        ])->assertOk();

        $this->withHeaders($csrfHeaders)->postJson('/api/v1/auth/session', [
            'email' => 'local-register@example.test',
            'password' => $password,
        ])->assertOk();
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});
