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

    public function origin(): string
    {
        $origin = rtrim((string) config('app.url'), '/');
        $parts = parse_url($origin);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', app()->environment(['local', 'testing']) ? ['http', 'https'] : ['https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || ! empty($parts['path'])) {
            throw new \LogicException('Unsupported identity origin.');
        }

        return $origin;
    }
}
