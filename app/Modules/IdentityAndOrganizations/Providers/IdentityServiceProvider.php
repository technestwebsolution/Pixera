<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Providers;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyDirectory;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\Contracts\MembershipAccess;
use App\Modules\IdentityAndOrganizations\Contracts\PlatformDirectory;
use App\Modules\IdentityAndOrganizations\Contracts\SettingsDirectory;
use App\Modules\IdentityAndOrganizations\Contracts\SimulatedIdentityDelivery;
use App\Modules\IdentityAndOrganizations\Policies\AgencyAccessPolicy;
use App\Modules\IdentityAndOrganizations\Repositories\EloquentAgencyDirectory;
use App\Modules\IdentityAndOrganizations\Repositories\EloquentAgencyWorkspace;
use App\Modules\IdentityAndOrganizations\Repositories\EloquentMembershipAccess;
use App\Modules\IdentityAndOrganizations\Repositories\EloquentPlatformDirectory;
use App\Modules\IdentityAndOrganizations\Repositories\EloquentSettingsDirectory;
use App\Modules\IdentityAndOrganizations\Services\IdentityEmails;
use App\Modules\IdentityAndOrganizations\Services\SimulateIdentityDelivery;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MembershipAccess::class, EloquentMembershipAccess::class);
        $this->app->bind(AgencyDirectory::class, EloquentAgencyDirectory::class);
        $this->app->bind(SettingsDirectory::class, EloquentSettingsDirectory::class);
        $this->app->bind(SimulatedIdentityDelivery::class, SimulateIdentityDelivery::class);
        $this->app->bind(AgencyWorkspace::class, EloquentAgencyWorkspace::class);
        $this->app->bind(PlatformDirectory::class, EloquentPlatformDirectory::class);
    }

    public function boot(): void
    {
        RateLimiter::for('identity-lifecycle-request', function (Request $request): array {
            $email = $request->input('email');
            $key = hash_hmac('sha256', is_string($email) ? mb_strtolower(trim($email)) : '', (string) config('app.key'));

            return [Limit::perMinute(10)->by('identity-request-ip:'.$request->ip()), Limit::perMinute(3)->by('identity-request-account:'.$key)];
        });
        RateLimiter::for('identity-lifecycle-consume', fn (Request $request) => Limit::perMinute(10)->by('identity-consume:'.$request->ip()));
        RateLimiter::for('platform-login', function (Request $request): array {
            $email = $request->input('email');
            $key = hash('sha256', is_string($email) ? mb_strtolower(trim($email)) : '');

            return [Limit::perMinute(20)->by('platform-ip:'.$request->ip()), Limit::perMinute(5)->by('platform-account:'.$key.':'.$request->ip())];
        });
        Gate::define('agency.dashboard', [AgencyAccessPolicy::class, 'viewDashboard']);
        RateLimiter::for('identity-registration', fn (Request $request) => Limit::perMinute(3)->by('register:'.$request->ip()));
        RateLimiter::for('identity-login', function (Request $request): array {
            $email = $request->input('email');
            $key = hash('sha256', is_string($email) ? IdentityEmails::canonical($email) : '');

            return [Limit::perMinute(20)->by('login-ip:'.$request->ip()), Limit::perMinute(5)->by('login-account:'.$key.':'.$request->ip())];
        });
    }
}
