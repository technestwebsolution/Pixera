<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveOAuthService;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveTokenManager;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleHostPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class GoogleDriveOAuthController
{
    public function status(
        Request $request,
        RequestMemberContext $contexts,
        StorageConnectionRepository $connections,
        MediaStorageProvider $storageProvider,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json([
                'data' => [
                    'integration_enabled' => false,
                    'connected' => false,
                    'status' => 'disabled',
                    'provider' => 'google_drive',
                ],
            ]);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $active = $connections->findActiveForAgency($actor->agencyReference);
        $latest = $active ?? AgencyStorageConnection::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('provider', 'google_drive')
            ->latest('updated_at')
            ->first();

        return response()->json([
            'data' => [
                'integration_enabled' => true,
                'connected' => $active !== null,
                'status' => $latest !== null ? $latest->status : 'disconnected',
                'provider' => 'google_drive',
                'account_email' => $active !== null ? $active->external_account_email : ($latest !== null ? $latest->external_account_email : null),
                'granted_scopes' => $active !== null ? ($active->granted_scopes ?? []) : [],
                'expires_at' => $active !== null ? $active->credential_expires_at?->toIso8601String() : null,
                'lifecycle_generation' => $latest !== null ? $latest->lifecycle_generation : 0,
                'last_error_code' => $latest !== null ? $latest->last_error_code : null,
                'upload_limits' => [
                    'mime_types' => config('media.storage.allowed_mime_types'),
                    'max_bytes' => (int) config('media.storage.max_upload_bytes'),
                ],
                'capabilities' => [
                    'auto_folder_sync' => $storageProvider->capabilities()->supportsAutoFolderSync,
                    'push_notifications' => $storageProvider->capabilities()->supportsPushNotifications,
                    'resumable_upload' => $storageProvider->capabilities()->supportsResumableUpload,
                    'folder_creation' => $storageProvider->capabilities()->supportsFolderCreation,
                    'content_checksum' => $storageProvider->capabilities()->supportsContentChecksum,
                ],
            ],
        ]);
    }

    public function connect(
        Request $request,
        RequestMemberContext $contexts,
        GoogleDriveOAuthService $oauth,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $validated = $request->validate([
            'return_to' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $sessionId = $request->hasSession() ? $request->session()->getId() : null;
            $intent = $oauth->initiateAuthorization($actor, (string) ($validated['return_to'] ?? '/settings/agency'), $sessionId);

            return response()->json(['data' => $intent], 201);
        } catch (MediaStorageAuthorizationException $e) {
            $status = $e->errorCode === 'integration_disabled' ? 503 : 403;

            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $status);
        }
    }

    public function callback(
        Request $request,
        GoogleDriveOAuthService $oauth,
        GoogleHostPolicy $hostPolicy,
    ): JsonResponse|RedirectResponse {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Authentication is required.'], 401);
        }

        $state = (string) $request->query('state', '');
        $code = $request->query('code');
        $oauthError = $request->query('error');
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;

        try {
            $result = $oauth->handleCallback(
                authenticatedUserId: (int) $user->getAuthIdentifier(),
                rawState: $state,
                authorizationCode: is_string($code) ? $code : null,
                oauthError: is_string($oauthError) ? $oauthError : null,
                sessionId: $sessionId,
            );

            $safeRedirect = $hostPolicy->assertSafeCallbackRedirectUrl($result['return_to'], 'drive_status=connected');

            if (! $request->expectsJson()) {
                return redirect()->to($safeRedirect);
            }

            return response()->json([
                'data' => [
                    'status' => $result['connection']->status,
                    'account_email' => $result['connection']->external_account_email,
                    'granted_scopes' => $result['connection']->granted_scopes,
                    'lifecycle_generation' => $result['connection']->lifecycle_generation,
                    'return_to' => $result['return_to'],
                    'redirect_url' => $safeRedirect,
                ],
            ]);
        } catch (MediaStorageAuthorizationException $e) {
            if (! $request->expectsJson()) {
                return redirect()->to($hostPolicy->assertSafeCallbackRedirectUrl('/settings/agency', 'drive_error='.rawurlencode($e->errorCode)));
            }

            $httpStatus = $e->errorCode === 'integration_disabled' ? 503 : (in_array($e->errorCode, ['permission_revoked', 'oauth_user_mismatch', 'oauth_session_mismatch'], true) ? 403 : 422);

            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $httpStatus);
        } catch (MediaStorageProviderException $e) {
            if (! $request->expectsJson()) {
                return redirect()->to($hostPolicy->assertSafeCallbackRedirectUrl('/settings/agency', 'drive_error=provider_unavailable'));
            }

            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 502);
        }
    }

    public function disconnect(
        Request $request,
        RequestMemberContext $contexts,
        StorageConnectionRepository $connections,
        GoogleDriveTokenManager $tokens,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json(['message' => 'Google Drive integration is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $active = $connections->findActiveForAgency($actor->agencyReference);
        if ($active === null) {
            return response()->json(['data' => ['status' => 'disconnected']]);
        }

        $tokens->revokeAndDisconnect($actor->agencyReference, $active->id);

        return response()->json(['data' => ['status' => 'revoked']]);
    }
}
