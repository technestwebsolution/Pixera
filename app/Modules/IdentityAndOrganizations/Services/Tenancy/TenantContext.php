<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\ResolveTrustedMemberContext;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\MemberSessions;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

final class TenantContext
{
    private ?MemberContext $actor = null;

    private ?int $generation = null;

    private ?string $scopedAgency = null;

    private ?string $database = null;

    private bool $privacyCleanup = false;

    public ?float $connectionMilliseconds = null;

    public function __construct(private TenantSecrets $secrets) {}

    public function select(MemberContext $actor): void
    {
        if (! config('tenancy.enabled')) {
            return;
        }
        $user = User::find($actor->principalReference);
        abort_unless($user !== null && MemberSessions::eligible($user), 403);
        $fresh = app(ResolveTrustedMemberContext::class)->execute($actor->principalReference, $actor->agencyReference)->context;
        abort_unless($fresh?->membershipReference === $actor->membershipReference, 403);
        if ($this->scopedAgency !== null || ($this->actor !== null && $this->actor != $actor)) {
            $this->clear();
        }
        $this->actor = $actor;
    }

    public function agency(): string
    {
        abort_unless($this->actor !== null || $this->scopedAgency !== null, 503, 'A verified tenant context is required.');

        return $this->actor?->agencyReference ?? $this->scopedAgency;
    }

    /** Resolve placement only; the owning module must still validate its capability or signed callback. */
    public function selectResource(string $kind, string $key): void
    {
        abort_unless(request()->is('api/v1/guest-shares/*', 'api/v1/gallery-access/*', 'api/v1/webhooks/google-drive', 'api/v1/integrations/google-drive/callback'), 403);
        $route = app(TenantResourceRoutes::class)->resolve($kind, $key);
        abort_unless($route !== null, 404, 'This resource is unavailable.');
        $this->selectAgencyScope($route->agency_id, (int) $route->generation);
    }

    public function selectWorker(string $agency, int $generation, bool $privacyCleanup = false): void
    {
        abort_unless(app()->runningInConsole(), 403);
        $this->selectAgencyScope($agency, $generation, $privacyCleanup);
    }

    public function hasSelection(): bool
    {
        return $this->actor !== null || $this->scopedAgency !== null;
    }

    public function hasServiceScope(): bool
    {
        return $this->scopedAgency !== null;
    }

    private function selectAgencyScope(string $agency, int $generation, bool $privacyCleanup = false): void
    {
        $central = DB::connection(config('tenancy.central_connection'));
        $registry = $central->table('tenant_databases')->where('agency_id', $agency)->first();
        abort_unless($registry !== null && $registry->status === 'ready' && (int) $registry->generation === $generation
            && $central->table('agencies')->where('id', $agency)->when(! $privacyCleanup, fn ($query) => $query->where('status', 'active'))->exists(), 409, 'This resource belongs to an unavailable or earlier studio generation.');
        $this->clear();
        $this->scopedAgency = $agency;
        $this->privacyCleanup = $privacyCleanup;
        $this->connection();
        abort_unless($this->generation === $generation, 409);
    }

    public function connection(): Connection
    {
        $agency = $this->agency();
        if ($this->database !== null) {
            return DB::connection('tenant');
        }
        $registry = DB::connection(config('tenancy.central_connection'))->table('tenant_databases')->where('agency_id', $agency)->first();
        abort_unless($registry !== null && $registry->status === 'ready'
            && (int) $registry->schema_version === config('tenancy.schema_version'), 503, 'This studio database is not ready.');
        if ($this->database === $registry->database_name && $this->generation === (int) $registry->generation) {
            return DB::connection('tenant');
        }
        $this->clearConnection();
        try {
            $secret = $this->secrets->read($registry->secret_reference);
            $placement = config('tenancy.placement.'.$registry->placement);
            if (! is_array($placement) || ! preg_match('/\Apixera_tenant_[a-f0-9]{32}\z/', $registry->database_name)
                || $secret['database'] !== $registry->database_name
                || $secret['username'] !== 'pixera_tr_'.substr($registry->database_name, strlen('pixera_tenant_'))) {
                throw new \RuntimeException;
            }
            config(['database.connections.tenant' => $placement + [
                'driver' => 'pgsql', 'database' => $registry->database_name,
                'username' => $secret['username'], 'password' => $secret['password'],
                'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public', 'timezone' => 'UTC',
            ]]);
            $started = hrtime(true);
            $connection = DB::connection('tenant');
            $identity = $connection->selectOne('select current_database() as database');
            $marker = $connection->table('tenant_identity')->where('id', 1)->first();
            if ($identity->database !== $registry->database_name || $marker === null
                || $marker->agency_id !== $agency || $marker->tenant_id !== $registry->id
                || (int) $marker->schema_version !== (int) $registry->schema_version
                || (int) $marker->generation !== (int) $registry->generation) {
                throw new \RuntimeException;
            }
            $this->database = $registry->database_name;
            $this->generation = (int) $registry->generation;
            $this->connectionMilliseconds = (hrtime(true) - $started) / 1e6;

            return $connection;
        } catch (\Throwable) {
            $this->clearConnection();
            abort(503, 'The studio database is unavailable.');
        }
    }

    public function generation(): int
    {
        $this->connection();

        return $this->generation;
    }

    public function assertReady(): void
    {
        $central = DB::connection(config('tenancy.central_connection'));
        abort_unless($central->table('agencies')->where('id', $this->agency())->when(! $this->privacyCleanup, fn ($query) => $query->where('status', 'active'))->exists(), 403);
        $registry = $central->table('tenant_databases')->where('agency_id', $this->agency())->first();
        abort_unless($registry !== null && $registry->status === 'ready' && $registry->database_name === $this->database
            && (int) $registry->generation === $this->generation && (int) $registry->schema_version === config('tenancy.schema_version'), 503);
    }

    public function namespace(string $key): string
    {
        $this->connection();

        return 'agency:'.$this->agency().':generation:'.$this->generation.':'.$key;
    }

    private function clearConnection(): void
    {
        DB::purge('tenant');
        config(['database.connections.tenant' => null]);
        $this->database = null;
        $this->generation = null;
        $this->connectionMilliseconds = null;
    }

    public function clear(): void
    {
        $this->clearConnection();
        $this->actor = null;
        $this->scopedAgency = null;
        $this->privacyCleanup = false;
    }
}
