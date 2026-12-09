<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services\GoogleDrive;

use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;

final class GoogleHostPolicy
{
    /** @var list<string> */
    private const array ALLOWED_GOOGLE_HOSTS = [
        'accounts.google.com',
        'oauth2.googleapis.com',
        'openidconnect.googleapis.com',
        'www.googleapis.com',
    ];

    public function assertApprovedGoogleEndpoint(string $url): string
    {
        $trimmed = trim($url);
        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            throw new MediaStorageAuthorizationException('Malformed Google integration endpoint.', 'invalid_endpoint', false);
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            throw new MediaStorageAuthorizationException('Outbound endpoint violates strict HTTPS Google host policy.', 'untrusted_endpoint', false);
        }

        if (! in_array($host, self::ALLOWED_GOOGLE_HOSTS, true)) {
            throw new MediaStorageAuthorizationException('Outbound host is outside approved Google API allow-list.', 'untrusted_host', false);
        }

        return $trimmed;
    }

    public function assertResumableUploadSessionUri(string $sessionUri): string
    {
        $validated = $this->assertApprovedGoogleEndpoint($sessionUri);
        $parts = parse_url($validated);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if ($host !== 'www.googleapis.com' || ! str_starts_with($path, '/upload/drive/v3/')) {
            throw new MediaStorageAuthorizationException('Resumable upload session URI is outside approved Google upload origin.', 'untrusted_upload_uri', false);
        }

        return $validated;
    }

    public function assertSafeReturnPath(string $returnTo): string
    {
        $trimmed = trim($returnTo);
        if ($trimmed === '' || ! str_starts_with($trimmed, '/') || str_starts_with($trimmed, '//') || str_contains($trimmed, '\\') || preg_match('/[\x00-\x1f]/', $trimmed) === 1) {
            return '/settings/agency';
        }

        return $trimmed;
    }

    public function assertSafeCallbackRedirectUrl(string $returnTo, string $queryString = ''): string
    {
        $safePath = $this->assertSafeReturnPath($returnTo);
        $suffix = $queryString !== '' ? '?'.ltrim($queryString, '?') : '';

        $frontendBase = trim((string) config('media.google_drive.frontend_url', ''));
        if ($frontendBase !== '') {
            $parts = parse_url($frontendBase);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            $allowedSchemes = app()->environment('local', 'testing') ? ['https', 'http'] : ['https'];

            if (is_array($parts) && in_array($scheme, $allowedSchemes, true) && $host !== '' && ! isset($parts['user']) && ! isset($parts['pass'])) {
                return rtrim($frontendBase, '/').$safePath.$suffix;
            }
        }

        return $safePath.$suffix;
    }

    public function assertApprovedWebhookUrl(string $webhookUrl): string
    {
        $trimmed = trim($webhookUrl);
        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            throw new MediaStorageAuthorizationException('Malformed Google Drive webhook address.', 'invalid_webhook_url', false);
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x1f]/', $trimmed) === 1) {
            throw new MediaStorageAuthorizationException('Google Drive webhook address must be a clean HTTPS URL without credentials.', 'invalid_webhook_url', false);
        }

        return $trimmed;
    }
}
