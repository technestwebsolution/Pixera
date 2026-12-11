<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services\GoogleDrive;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Models\StorageNotificationChannel;
use App\Modules\MediaAndGalleries\Models\StorageOAuthState;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

final class GoogleDriveOAuthService
{
    public const string REQUIRED_PERMISSION = 'agency.settings.update';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly GoogleHostPolicy $hostPolicy,
        private readonly StorageConnectionRepository $connections,
    ) {}

    /**
     * @return array{authorization_url: string, expires_at: string}
     */
    public function initiateAuthorization(
        MemberContext $actor,
        string $returnTo = '/settings/agency',
        ?string $sessionId = null,
    ): array {
        $this->assertEnabled();

        [$clientId, , $redirectUri] = $this->configuredClient();
        $this->assertActorPermitted($actor->agencyReference, $actor->principalReference);

        $rawState = bin2hex(random_bytes(32));
        $stateHash = hash('sha256', $rawState);
        $sessionHash = is_string($sessionId) && trim($sessionId) !== '' ? hash('sha256', trim($sessionId)) : null;
        $codeVerifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $ttlSeconds = max(60, (int) config('media.google_drive.oauth_state_ttl_seconds', 600));
        $expiresAt = now()->addSeconds($ttlSeconds);

        StorageOAuthState::query()->create([
            'agency_id' => $actor->agencyReference,
            'user_id' => $actor->principalReference,
            'session_id_hash' => $sessionHash,
            'provider' => 'google_drive',
            'state_hash' => $stateHash,
            'encrypted_code_verifier' => $codeVerifier,
            'redirect_uri' => $redirectUri,
            'return_to' => $this->hostPolicy->assertSafeReturnPath($returnTo),
            'expires_at' => $expiresAt,
        ]);

        /** @var list<string> $scopes */
        $scopes = config('media.google_drive.scopes', [
            'https://www.googleapis.com/auth/drive.readonly',
            'https://www.googleapis.com/auth/drive.file',
            'https://www.googleapis.com/auth/userinfo.email',
        ]);

        $authEndpoint = $this->hostPolicy->assertApprovedGoogleEndpoint((string) config('services.google_drive.oauth_authorize_url', 'https://accounts.google.com/o/oauth2/v2/auth'));
        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'state' => $rawState,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return [
            'authorization_url' => $authEndpoint.'?'.$query,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * @return array{connection: AgencyStorageConnection, return_to: string}
     */
    public function handleCallback(
        int $authenticatedUserId,
        string $rawState,
        ?string $authorizationCode,
        ?string $oauthError = null,
        ?string $sessionId = null,
    ): array {
        $this->assertEnabled();

        if (trim($rawState) === '') {
            throw new MediaStorageAuthorizationException('OAuth state parameter is missing.', 'oauth_invalid_state', true);
        }

        $stateHash = hash('sha256', $rawState);
        $currentSessionHash = is_string($sessionId) && trim($sessionId) !== '' ? hash('sha256', trim($sessionId)) : null;
        $now = now();

        $candidate = StorageOAuthState::query()
            ->where('state_hash', $stateHash)
            ->first();

        if ($candidate === null || $candidate->consumed_at !== null || $candidate->expires_at->lessThanOrEqualTo($now)) {
            throw new MediaStorageAuthorizationException('OAuth authorization state is invalid, expired, or already used.', 'oauth_state_unusable', true);
        }

        // Validate user, session, and current studio permission BEFORE consuming state so cross-session
        // or cross-user replay attempts cannot invalidate the initiator's legitimate pending state.
        if ($candidate->user_id !== $authenticatedUserId) {
            throw new MediaStorageAuthorizationException('Authenticated user does not match OAuth authorization initiator.', 'oauth_user_mismatch', true);
        }

        if ($candidate->session_id_hash !== null) {
            if ($currentSessionHash === null || ! hash_equals((string) $candidate->session_id_hash, $currentSessionHash)) {
                throw new MediaStorageAuthorizationException('Authenticated browser session does not match OAuth authorization initiator.', 'oauth_session_mismatch', true);
            }
        }

        $this->assertActorPermitted($candidate->agency_id, $authenticatedUserId);

        $codeVerifier = (string) $candidate->encrypted_code_verifier;

        /** @var ?StorageOAuthState $stateRecord */
        $stateRecord = DB::transaction(function () use ($candidate, $stateHash, $authenticatedUserId, $now): ?StorageOAuthState {
            $query = StorageOAuthState::query()
                ->where('id', $candidate->id)
                ->where('state_hash', $stateHash)
                ->where('user_id', $authenticatedUserId)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', $now);

            if ($candidate->session_id_hash !== null) {
                $query->where('session_id_hash', $candidate->session_id_hash);
            }

            $consumed = $query->update([
                'consumed_at' => $now,
                'encrypted_code_verifier' => Crypt::encryptString(''),
                'updated_at' => $now,
            ]);

            if ($consumed !== 1) {
                return null;
            }

            return $candidate->fresh();
        });

        if ($stateRecord === null) {
            throw new MediaStorageAuthorizationException('OAuth authorization state is invalid, expired, or already used.', 'oauth_state_unusable', true);
        }

        if ($oauthError !== null && trim($oauthError) !== '') {
            $sanitized = $oauthError === 'access_denied' ? 'Google Drive authorization was cancelled.' : 'Google Drive authorization was declined.';
            throw new MediaStorageAuthorizationException($sanitized, 'oauth_cancelled', true);
        }

        if ($authorizationCode === null || trim($authorizationCode) === '') {
            throw new MediaStorageAuthorizationException('Google authorization code was not returned.', 'oauth_missing_code', true);
        }

        [$clientId, $clientSecret, $configuredRedirectUri] = $this->configuredClient();
        if (! hash_equals($configuredRedirectUri, $stateRecord->redirect_uri)) {
            throw new MediaStorageAuthorizationException('OAuth callback redirect URI does not match active configuration.', 'oauth_redirect_mismatch', true);
        }

        if (trim($codeVerifier) === '') {
            throw new MediaStorageAuthorizationException('Missing PKCE verification state.', 'oauth_pkce_missing', true);
        }

        $tokenEndpoint = $this->hostPolicy->assertApprovedGoogleEndpoint((string) config('services.google_drive.oauth_exchange_url', 'https://oauth2.googleapis.com/token'));
        $connectTimeout = (int) config('services.google_drive.connect_timeout', 5);
        $timeout = (int) config('services.google_drive.timeout', 30);

        try {
            $tokenResponse = $this->http->asForm()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->withoutRedirecting()
                ->post($tokenEndpoint, [
                    'code' => $authorizationCode,
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'redirect_uri' => $configuredRedirectUri,
                    'grant_type' => 'authorization_code',
                    'code_verifier' => $codeVerifier,
                ]);
        } catch (ConnectionException) {
            throw new MediaStorageProviderException('Unable to reach Google OAuth endpoint during callback.', 'oauth_network_timeout', true, null);
        }

        if (! $tokenResponse->successful()) {
            $err = (string) ($tokenResponse->json('error') ?? '');
            if ($tokenResponse->status() === 400 || $tokenResponse->status() === 401) {
                throw new MediaStorageAuthorizationException(
                    $err === 'invalid_grant' ? 'Authorization code or PKCE verification failed.' : 'Google rejected the authorization exchange.',
                    'oauth_exchange_rejected',
                    true,
                );
            }
            throw new MediaStorageProviderException('Google OAuth token exchange failed.', 'oauth_exchange_error', $tokenResponse->status() === 429 || $tokenResponse->serverError(), $tokenResponse->status());
        }

        $accessCredential = $tokenResponse->json('access_token');
        $refreshCredential = $tokenResponse->json('refresh_token');
        $expiresIn = (int) ($tokenResponse->json('expires_in') ?? 3600);
        $grantedScopeString = trim((string) ($tokenResponse->json('scope') ?? ''));

        if (! is_string($accessCredential) || trim($accessCredential) === '') {
            throw new MediaStorageProviderException('Google OAuth token response was incomplete.', 'oauth_malformed_response', false, $tokenResponse->status());
        }

        $grantedScopes = array_values(array_filter(preg_split('/\s+/', $grantedScopeString) ?: []));
        $this->assertRequiredScopesGranted($grantedScopes);

        $userInfo = $this->fetchVerifiedGoogleUserInfo($accessCredential);
        $externalAccountId = $userInfo['sub'];
        $externalAccountEmail = $userInfo['email'];

        /** @var AgencyStorageConnection $connection */
        $connection = Cache::lock(MediaDatabase::cacheKey('pixera:gdrive:oauth-connect:'.$stateRecord->agency_id), 30)
            ->block(15, fn (): AgencyStorageConnection => DB::transaction(function () use (
                $stateRecord,
                $authenticatedUserId,
                $externalAccountId,
                $externalAccountEmail,
                $accessCredential,
                $refreshCredential,
                $expiresIn,
                $grantedScopes,
            ): AgencyStorageConnection {
                $active = $this->connections->findActiveForAgency($stateRecord->agency_id);
                $usableRefresh = is_string($refreshCredential) && trim($refreshCredential) !== '' ? $refreshCredential : null;
                $hasNewRefresh = $usableRefresh !== null;

                $sameAccountTarget = $active !== null && $active->external_account_id === $externalAccountId
                    ? $active
                    : ($active === null
                        ? AgencyStorageConnection::query()
                            ->where('agency_id', $stateRecord->agency_id)
                            ->where('provider', 'google_drive')
                            ->where('external_account_id', $externalAccountId)
                            ->whereIn('status', ['revoked', 'disconnected'])
                            ->latest('updated_at')
                            ->first()
                        : null);

                if ($sameAccountTarget !== null) {
                    $preservedRefresh = $usableRefresh ?? $sameAccountTarget->encrypted_refresh_credential;
                    if (! is_string($preservedRefresh) || trim($preservedRefresh) === '') {
                        throw new MediaStorageAuthorizationException('Google did not issue a refresh credential; re-consent is required.', 'oauth_missing_refresh', true);
                    }

                    $sameAccountTarget->forceFill([
                        'external_account_email' => $externalAccountEmail ?? $sameAccountTarget->external_account_email,
                        'encrypted_access_credential' => $accessCredential,
                        'encrypted_refresh_credential' => $preservedRefresh,
                        'credential_expires_at' => now()->addSeconds(max(60, $expiresIn)),
                        'refresh_token_issued_at' => $hasNewRefresh ? now() : ($sameAccountTarget->refresh_token_issued_at ?? now()),
                        'granted_scopes' => $grantedScopes,
                        'status' => 'active',
                        'lifecycle_generation' => $sameAccountTarget->lifecycle_generation + 1,
                        'connected_by_user_id' => $authenticatedUserId,
                        'last_verified_at' => now(),
                        'revoked_at' => null,
                        'last_error_code' => null,
                    ])->save();

                    StorageLinkedFolder::query()
                        ->where('agency_id', $stateRecord->agency_id)
                        ->where('storage_connection_id', $sameAccountTarget->id)
                        ->where('sync_status', 'active')
                        ->where('sync_phase', 'reauth_required')
                        ->update([
                            'sync_phase' => 'idle',
                            'last_error_code' => null,
                            'last_error_message' => null,
                            'updated_at' => now(),
                        ]);

                    return $sameAccountTarget->fresh();
                }

                if ($usableRefresh === null) {
                    $priorSameAccount = AgencyStorageConnection::query()
                        ->where('agency_id', $stateRecord->agency_id)
                        ->where('provider', 'google_drive')
                        ->where('external_account_id', $externalAccountId)
                        ->whereNotNull('encrypted_refresh_credential')
                        ->latest('updated_at')
                        ->first();

                    if ($priorSameAccount !== null && is_string($priorSameAccount->encrypted_refresh_credential) && trim($priorSameAccount->encrypted_refresh_credential) !== '') {
                        $usableRefresh = $priorSameAccount->encrypted_refresh_credential;
                    }
                }

                if ($usableRefresh === null) {
                    throw new MediaStorageAuthorizationException('Google did not grant offline refresh access; approve offline consent to connect.', 'oauth_missing_refresh', true);
                }

                if ($active !== null) {
                    $now = now();
                    $active->forceFill([
                        'status' => 'disconnected',
                        'lifecycle_generation' => $active->lifecycle_generation + 1,
                        'encrypted_access_credential' => null,
                        'encrypted_refresh_credential' => null,
                        'credential_expires_at' => null,
                        'revoked_at' => $now,
                        'last_error_code' => 'replaced_by_another_account',
                    ])->save();

                    StorageNotificationChannel::query()
                        ->where('agency_id', $stateRecord->agency_id)
                        ->where('storage_connection_id', $active->id)
                        ->where('status', 'active')
                        ->update([
                            'status' => 'stopped',
                            'registration_status' => 'stopped',
                            'stopped_at' => $now,
                            'last_error_code' => 'replaced_by_another_account',
                            'updated_at' => $now,
                        ]);

                    StorageLinkedFolder::query()
                        ->where('agency_id', $stateRecord->agency_id)
                        ->where('storage_connection_id', $active->id)
                        ->where('sync_status', 'active')
                        ->update([
                            'sync_phase' => 'reauth_required',
                            'last_error_code' => 'replaced_by_another_account',
                            'last_error_message' => 'Google Drive account was replaced; re-link folders to the active account.',
                            'updated_at' => $now,
                        ]);
                }

                $maxGen = (int) (AgencyStorageConnection::query()
                    ->where('agency_id', $stateRecord->agency_id)
                    ->max('lifecycle_generation') ?? 0);

                $created = $this->connections->connectActive(
                    agencyId: $stateRecord->agency_id,
                    provider: 'google_drive',
                    externalAccountId: $externalAccountId,
                    externalAccountEmail: $externalAccountEmail,
                    accessCredential: $accessCredential,
                    refreshCredential: $usableRefresh,
                    credentialExpiresAt: now()->addSeconds(max(60, $expiresIn))->toDateTimeImmutable(),
                    grantedScopes: $grantedScopes,
                    connectedByUserId: $authenticatedUserId,
                );

                $created->forceFill([
                    'lifecycle_generation' => $maxGen + 1,
                    'refresh_token_issued_at' => now(),
                ])->save();

                return $created->fresh();
            }));

        return [
            'connection' => $connection,
            'return_to' => $this->hostPolicy->assertSafeReturnPath((string) ($stateRecord->return_to ?? '/settings/agency')),
        ];
    }

    /**
     * @return array{sub: string, email: ?string}
     */
    private function fetchVerifiedGoogleUserInfo(string $accessCredential): array
    {
        $userInfoEndpoint = $this->hostPolicy->assertApprovedGoogleEndpoint((string) config('services.google_drive.oauth_userinfo_url', 'https://openidconnect.googleapis.com/v1/userinfo'));

        try {
            $response = $this->http->withToken($accessCredential)
                ->connectTimeout((int) config('services.google_drive.connect_timeout', 5))
                ->timeout((int) config('services.google_drive.timeout', 15))
                ->withoutRedirecting()
                ->get($userInfoEndpoint);
        } catch (ConnectionException) {
            throw new MediaStorageProviderException('Unable to retrieve connected Google account identity.', 'userinfo_network_timeout', true, null);
        }

        if (! $response->successful()) {
            throw new MediaStorageAuthorizationException('Unable to verify connected Google account identity.', 'userinfo_rejected', true);
        }

        $sub = trim((string) ($response->json('sub') ?? ''));
        if ($sub === '') {
            throw new MediaStorageAuthorizationException('Google account identity claim [sub] was missing.', 'userinfo_missing_sub', true);
        }

        $email = $response->json('email');

        return [
            'sub' => $sub,
            'email' => is_string($email) && trim($email) !== '' ? trim($email) : null,
        ];
    }

    /**
     * @param  list<string>  $grantedScopes
     */
    private function assertRequiredScopesGranted(array $grantedScopes): void
    {
        $requiredDriveScopes = [
            'https://www.googleapis.com/auth/drive.readonly',
            'https://www.googleapis.com/auth/drive.file',
        ];

        foreach ($requiredDriveScopes as $scope) {
            if (! in_array($scope, $grantedScopes, true)) {
                throw new MediaStorageAuthorizationException('Required Google Drive permissions were not granted.', 'oauth_insufficient_scopes', true);
            }
        }
    }

    private function assertEnabled(): void
    {
        if (config('media.google_drive.enabled') !== true) {
            throw new MediaStorageAuthorizationException('Google Drive integration is currently disabled.', 'integration_disabled', false);
        }
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function configuredClient(): array
    {
        $clientId = trim((string) config('services.google_drive.client_id', ''));
        $clientSecret = trim((string) config('services.google_drive.client_secret', ''));
        $redirectUri = trim((string) config('services.google_drive.redirect_uri', ''));

        if ($clientId === '' || $clientSecret === '' || $redirectUri === '') {
            throw new MediaStorageAuthorizationException('Google Drive OAuth configuration is incomplete.', 'oauth_unconfigured', false);
        }

        $parts = parse_url($redirectUri);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        $isLoopback = in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || str_ends_with($host, '.test');
        if ($scheme !== 'https' && ! (app()->environment(['local', 'testing']) && $isLoopback)) {
            throw new MediaStorageAuthorizationException('Google OAuth redirect URI must use HTTPS.', 'oauth_insecure_redirect', false);
        }

        return [$clientId, $clientSecret, $redirectUri];
    }

    private function assertActorPermitted(string $agencyId, int $userId): void
    {
        $agency = Agency::query()->where('id', $agencyId)->where('status', 'active')->first();
        if ($agency === null) {
            throw new MediaStorageAuthorizationException('Agency is inactive or unavailable.', 'agency_inactive', false);
        }

        $membership = AgencyMembership::query()
            ->where('agency_id', $agencyId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->where('onboarding_status', 'ready')
            ->with('roles.permissions')
            ->first();

        if ($membership === null) {
            throw new MediaStorageAuthorizationException('User is not an active studio member.', 'membership_inactive', false);
        }

        $hasPermission = $membership->roles
            ->where('status', 'active')
            ->flatMap(static fn ($role) => $role->permissions->pluck('key'))
            ->contains(self::REQUIRED_PERMISSION);

        if (! $hasPermission) {
            throw new MediaStorageAuthorizationException('Studio administrator permission is required to manage Google Drive.', 'permission_revoked', false);
        }
    }
}
