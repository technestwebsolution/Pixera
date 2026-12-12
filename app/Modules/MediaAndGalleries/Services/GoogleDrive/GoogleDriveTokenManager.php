<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services\GoogleDrive;

use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Models\StorageNotificationChannel;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;

final class GoogleDriveTokenManager
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly GoogleHostPolicy $hostPolicy,
    ) {}

    public function validAccessToken(string $agencyId, string $connectionId, bool $forceRefresh = false): string
    {
        $connection = AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('id', $connectionId)
            ->where('status', 'active')
            ->first();

        if ($connection === null) {
            throw new MediaStorageAuthorizationException('Google Drive connection is not active for this agency.', 'connection_inactive', true);
        }

        $leeway = max(0, (int) config('media.google_drive.refresh_leeway_seconds', 120));
        $currentAccess = $connection->encrypted_access_credential;
        $expiresAt = $connection->credential_expires_at;

        if (! $forceRefresh
            && is_string($currentAccess)
            && $currentAccess !== ''
            && ($expiresAt === null || $expiresAt->greaterThan(now()->addSeconds($leeway)))) {
            return $currentAccess;
        }

        $capturedGeneration = $connection->lifecycle_generation;

        /** @var string $refreshed */
        $refreshed = Cache::lock(MediaDatabase::cacheKey('pixera:gdrive:refresh:'.$agencyId.':'.$connectionId), 15)
            ->block(10, function () use ($agencyId, $connectionId, $capturedGeneration, $leeway, $forceRefresh): string {
                $locked = AgencyStorageConnection::query()
                    ->where('agency_id', $agencyId)
                    ->where('id', $connectionId)
                    ->first();

                if ($locked === null || $locked->status !== 'active' || $locked->lifecycle_generation !== $capturedGeneration) {
                    throw new MediaStorageAuthorizationException('Google Drive connection was revoked or replaced during refresh.', 'connection_superseded', true);
                }

                $latestAccess = $locked->encrypted_access_credential;
                $latestExpiresAt = $locked->credential_expires_at;
                if (! $forceRefresh
                    && is_string($latestAccess)
                    && $latestAccess !== ''
                    && ($latestExpiresAt === null || $latestExpiresAt->greaterThan(now()->addSeconds($leeway)))) {
                    return $latestAccess;
                }

                $refreshCredential = $locked->encrypted_refresh_credential;
                if (! is_string($refreshCredential) || trim($refreshCredential) === '') {
                    $this->markRevoked($locked, 'missing_refresh_token');
                    throw new MediaStorageAuthorizationException('Google Drive refresh credential is unavailable; reconnect your account.', 'missing_refresh_token', true);
                }

                $clientId = trim((string) config('services.google_drive.client_id', ''));
                $clientSecret = trim((string) config('services.google_drive.client_secret', ''));
                if ($clientId === '' || $clientSecret === '') {
                    throw new MediaStorageAuthorizationException('Google Drive OAuth client configuration is incomplete.', 'oauth_unconfigured', false);
                }

                $tokenEndpoint = $this->hostPolicy->assertApprovedGoogleEndpoint((string) config('services.google_drive.oauth_exchange_url', 'https://oauth2.googleapis.com/token'));
                $connectTimeout = (int) config('services.google_drive.connect_timeout', 5);
                $timeout = (int) config('services.google_drive.timeout', 30);

                try {
                    $response = $this->http->asForm()
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withoutRedirecting()
                        ->post($tokenEndpoint, [
                            'client_id' => $clientId,
                            'client_secret' => $clientSecret,
                            'refresh_token' => $refreshCredential,
                            'grant_type' => 'refresh_token',
                        ]);
                } catch (ConnectionException $e) {
                    throw new MediaStorageProviderException('Unable to reach Google OAuth service for token refresh.', 'oauth_network_timeout', true, null);
                }

                if ($response->status() === 400 || $response->status() === 401) {
                    $error = (string) ($response->json('error') ?? '');
                    if ($error === 'invalid_grant' || $error === 'unauthorized_client' || $response->status() === 401) {
                        $this->markRevoked($locked, 'oauth_invalid_grant');
                        throw new MediaStorageAuthorizationException('Google Drive authorization expired or was revoked; reconnect your account.', 'oauth_invalid_grant', true);
                    }
                }

                if (! $response->successful()) {
                    $retryable = $response->status() === 429 || $response->serverError();
                    throw new MediaStorageProviderException('Google OAuth token refresh failed.', 'oauth_refresh_failed', $retryable, $response->status());
                }

                $newAccess = $response->json('access_token');
                $expiresIn = (int) ($response->json('expires_in') ?? 3600);
                $replacementRefresh = $response->json('refresh_token');

                if (! is_string($newAccess) || trim($newAccess) === '') {
                    throw new MediaStorageProviderException('Google OAuth returned an empty access credential.', 'malformed_oauth_response', false, $response->status());
                }

                $persisted = DB::transaction(function () use ($locked, $capturedGeneration, $newAccess, $expiresIn, $replacementRefresh): bool {
                    $fresh = AgencyStorageConnection::query()
                        ->where('id', $locked->id)
                        ->where('agency_id', $locked->agency_id)
                        ->where('status', 'active')
                        ->where('lifecycle_generation', $capturedGeneration)
                        ->first();

                    if ($fresh === null) {
                        return false;
                    }

                    $fresh->encrypted_access_credential = $newAccess;
                    $fresh->credential_expires_at = now()->addSeconds(max(60, $expiresIn))->toImmutable();
                    $fresh->last_verified_at = now()->toImmutable();
                    $fresh->last_error_code = null;

                    if (is_string($replacementRefresh) && trim($replacementRefresh) !== '') {
                        $fresh->encrypted_refresh_credential = $replacementRefresh;
                        $fresh->refresh_token_issued_at = now()->toImmutable();
                    }

                    $fresh->save();

                    return true;
                });

                if (! $persisted) {
                    throw new MediaStorageAuthorizationException('Google Drive connection changed concurrently during refresh; reconnect if required.', 'connection_superseded', true);
                }

                return $newAccess;
            });

        return $refreshed;
    }

    public function revokeAndDisconnect(string $agencyId, string $connectionId): void
    {
        $connection = AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('id', $connectionId)
            ->first();

        if ($connection === null) {
            throw new MediaStorageAuthorizationException('Google Drive connection was not found.', 'connection_not_found', false);
        }

        $credentialToRevoke = $connection->encrypted_refresh_credential ?? $connection->encrypted_access_credential;

        DB::transaction(function () use ($connection): void {
            $fresh = AgencyStorageConnection::query()
                ->where('agency_id', $connection->agency_id)
                ->where('id', $connection->id)
                ->first();

            if ($fresh === null) {
                return;
            }

            $fresh->forceFill([
                'status' => 'revoked',
                'lifecycle_generation' => $fresh->lifecycle_generation + 1,
                'encrypted_access_credential' => null,
                'encrypted_refresh_credential' => null,
                'credential_expires_at' => null,
                'revoked_at' => now(),
                'last_error_code' => 'disconnected_by_agency',
            ])->save();

            $this->deactivateConnectionSyncState((string) $fresh->agency_id, (string) $fresh->id, 'disconnected_by_agency');
        });

        if (is_string($credentialToRevoke) && trim($credentialToRevoke) !== '') {
            try {
                $revokeEndpoint = $this->hostPolicy->assertApprovedGoogleEndpoint((string) config('services.google_drive.oauth_revoke_url', 'https://oauth2.googleapis.com/revoke'));
                $this->http->asForm()
                    ->connectTimeout((int) config('services.google_drive.connect_timeout', 5))
                    ->timeout((int) config('services.google_drive.timeout', 15))
                    ->withoutRedirecting()
                    ->post($revokeEndpoint, ['token' => $credentialToRevoke]);
            } catch (\Throwable) {
                // Local revocation has already succeeded fail-closed; remote revoke failure must not leave local tokens active.
            }
        }
    }

    private function markRevoked(AgencyStorageConnection $connection, string $errorCode): void
    {
        DB::transaction(function () use ($connection, $errorCode): void {
            $fresh = AgencyStorageConnection::query()
                ->where('agency_id', $connection->agency_id)
                ->where('id', $connection->id)
                ->where('status', 'active')
                ->where('lifecycle_generation', $connection->lifecycle_generation)
                ->first();

            if ($fresh === null) {
                return;
            }

            $fresh->forceFill([
                'status' => 'revoked',
                'lifecycle_generation' => $fresh->lifecycle_generation + 1,
                'encrypted_access_credential' => null,
                'credential_expires_at' => null,
                'revoked_at' => now(),
                'last_error_code' => $errorCode,
            ])->save();

            $this->deactivateConnectionSyncState((string) $fresh->agency_id, (string) $fresh->id, $errorCode);
        });
    }

    private function deactivateConnectionSyncState(string $agencyId, string $connectionId, string $errorCode): void
    {
        $now = now();
        StorageNotificationChannel::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connectionId)
            ->where('status', 'active')
            ->update([
                'status' => 'stopped',
                'registration_status' => 'stopped',
                'stopped_at' => $now,
                'last_error_code' => substr($errorCode, 0, 64),
                'updated_at' => $now,
            ]);

        StorageLinkedFolder::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connectionId)
            ->where('sync_status', 'active')
            ->update([
                'sync_phase' => 'reauth_required',
                'last_error_code' => substr($errorCode, 0, 64),
                'updated_at' => $now,
            ]);
    }
}
