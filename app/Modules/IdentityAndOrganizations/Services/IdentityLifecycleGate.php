<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;

final class IdentityLifecycleGate
{
    public function enabled(): bool
    {
        return config('identity.runtime_enabled') === true && config('identity.lifecycle_enabled') === true;
    }

    public function requireEnabled(): void
    {
        abort_unless($this->enabled(), 503, 'Identity lifecycle is awaiting operational activation.');
        if (config('auth.defaults.passwords') !== 'users' || config('auth.passwords.users.provider') !== 'users' ||
         config('auth.passwords.users.table') !== 'password_reset_tokens' || (config('auth.passwords.users.driver') ?? 'database') !== 'database' ||
         ! in_array(config('auth.passwords.users.connection'), [null, config('database.default')], true) || config('auth.providers.users.model') !== User::class) {
            throw new \LogicException('Unsupported identity password broker configuration.');
        }
    }

    public function requireProof(): void
    {
        $this->requireEnabled();
        abort_unless(config('identity.email_link_proof_approved') === true, 503, 'Identity proof policy is awaiting approval.');
    }

    public function smtpAllowed(): bool
    {
        return $this->enabled() && config('identity.email_link_proof_approved') === true && config('identity.smtp_sending_enabled') === true && config('identity.delivery_mode') === 'smtp';
    }

    public function demoLocalCaptureAllowed(): bool
    {
        return app()->environment('demo')
            && $this->enabled()
            && config('identity.email_link_proof_approved') === true
            && config('identity.demo_local_verification_enabled') === true
            && ! $this->smtpAllowed();
    }

    public function localCaptureAllowed(): bool
    {
        if (! app()->environment('local')
            || ! $this->enabled()
            || config('identity.email_link_proof_approved') !== true
            || config('identity.local_verification_capture_enabled') !== true
            || $this->smtpAllowed()) {
            return false;
        }

        try {
            $host = parse_url($this->origin(), PHP_URL_HOST);

            return is_string($host) && in_array($host, ['127.0.0.1', 'localhost'], true);
        } catch (\Throwable) {
            return false;
        }
    }

    public function origin(): string
    {
        $origin = rtrim((string) config('app.url'), '/');
        $parts = parse_url($origin);
        $httpPermitted = app()->environment(['local', 'testing'])
            || (app()->environment('demo') && is_array($parts) && in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost'], true));

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', $httpPermitted ? ['http', 'https'] : ['https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || ! empty($parts['path'])) {
            throw new \LogicException('Unsupported identity origin.');
        }

        return $origin;
    }
}
