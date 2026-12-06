<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\DTOs\SignInInput;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class PlatformSessions
{
    public const KEY = 'pixera.platform_context';

    public function __construct(private readonly PlatformAccess $access, private readonly PlatformAudit $audit, private readonly MemberSessions $sessions) {}

    public function login(SignInInput $input, Session $session): array
    {
        $this->sessions->logout($session);
        $guard = Auth::guard('web');
        $accepted = $guard->attemptWhen(['id' => ($principal = IdentityEmails::principal($input->email())) === null ? [] : [$principal], 'password' => $input->password()], fn ($user) => $user instanceof User && $this->access->eligible($user) !== null);
        if (! $accepted) {
            throw new AuthenticationException;
        }
        try {
            $context = $this->access->eligible($guard->user());
            if ($context === null) {
                throw new AuthenticationException;
            }
            $session->regenerate();
            $session->put('password_hash_web', $guard->hashPasswordForCookie($guard->user()->getAuthPassword()));
            $session->put(self::KEY, ['principal' => $context->principal, 'administrator' => $context->administrator]);
            $this->audit->record($context, 'platform.authentication.succeeded', 'administrator', (string) $context->administrator);

            return ['user' => ['id' => $context->principal, 'name' => $guard->user()->name], 'capabilities' => $this->access->capabilities($context)];
        } catch (\Throwable $e) {
            $this->sessions->logout($session);
            throw $e;
        }
    }

    public function current(Request $request): ?PlatformContext
    {
        $raw = $request->session()->get(self::KEY);
        $user = $request->user();
        try {
            if (! is_array($raw) || array_keys($raw) !== ['principal', 'administrator'] || ! is_int($raw['principal']) || ! is_int($raw['administrator'])
                || ! $user instanceof User || $raw['principal'] !== $user->id || $request->session()->has(MemberSessions::CONTEXT_KEY)) {
                throw new \RuntimeException;
            }
            $context = $this->access->eligible($user->fresh());
            if ($context === null || $context->administrator !== $raw['administrator']) {
                throw new \RuntimeException;
            }

            return $context;
        } catch (\Throwable) {
            $request->session()->forget(self::KEY);
            if ($raw !== null) {
                $this->sessions->logout($request->session());
            }

            return null;
        }
    }

    public function logout(Request $request): void
    {
        abort_unless($request->session()->has(self::KEY), 403);
        try {
            if ($c = $this->current($request)) {
                $this->audit->record($c, 'platform.authentication.logout', 'administrator', (string) $c->administrator);
            }
        } finally {
            $this->sessions->logout($request->session());
        }
    }
}
