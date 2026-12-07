<?php

declare(strict_types=1);
test('lifecycle page shells are safe and unapproved APIs remain unregistered', function () {
    $this->withoutVite();
    foreach (['/forgot-password', '/reset-password', '/activate', '/accept-invitation', '/verify-email'] as $path) {
        $this->get($path)->assertOk()->assertViewIs('app')->assertSee('data-lifecycle-enabled="false"', false);
    }
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'synthetic@example.test'])->assertNotFound();
    expect(config('identity.email_link_proof_approved'))->toBeFalse();
    expect(config('identity.smtp_sending_enabled'))->toBeFalse();
});
