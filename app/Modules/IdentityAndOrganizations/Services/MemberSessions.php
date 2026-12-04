<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\DTOs\SignInInput;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\RequestGuard;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Contracts\Session\Session;
use LogicException;

final class MemberSessions
{
    public const CONTEXT_KEY = 'pixera.member_context';

    public function __construct(private readonly Factory $auth) {}

    public function login(SignInInput $input, Session $session): User
    {
        $guard = $this->guard();
        $session->forget(self::CONTEXT_KEY);
        $session->forget(PlatformSessions::KEY);
        if ($guard->check()) {
            $guard->logout();
        }
        $this->forgetSanctumIdentity();
        $accepted = $guard->attemptWhen(['id' => ($principal = IdentityEmails::principal($input->email())) === null ? [] : [$principal], 'password' => $input->password()], fn ($user): bool => $user instanceof User && self::eligible($user));
        if (! $accepted) {
            throw new AuthenticationException('The provided credentials could not be accepted.');
        }
        $session->regenerate();
        $session->put('password_hash_web', $guard->hashPasswordForCookie($guard->user()->getAuthPassword()));
        $this->forgetSanctumIdentity();

        return $guard->user();
    }

    public static function eligible(User $user): bool
    {
        return ($user->identity_status ?? 'active') === 'active' && (
            $user->email_verified_at !== null || (app()->environment('local') && config('identity.allow_unverified_local') === true)
        );
    }

    public function logout(Session $session): void
    {
        $this->guard()->logout();
        $session->invalidate();
        $session->regenerateToken();
        $this->forgetSanctumIdentity();
    }

    private function forgetSanctumIdentity(): void
    {
        $guard = $this->auth->guard('sanctum');
        if ($guard instanceof RequestGuard) {
            $guard->forgetUser();
        }
    }

    private function guard(): SessionGuard
    {
        $guard = $this->auth->guard('web');
        if (! $guard instanceof SessionGuard) {
            throw new LogicException('Unsupported first-party authentication guard.');
        }

        return $guard;
    }
}
