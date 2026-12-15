<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Models\User;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\IdentityAndOrganizations\Services\IdentityEmails;
use App\Modules\IdentityAndOrganizations\Services\ProvisionRoleTemplates;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Services\FaceImagePreparationService;
use App\Modules\MediaAndGalleries\Services\PhysicalFileCleanupService;
use App\Modules\MediaAndGalleries\Services\PrivateThumbnailService;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Prepares and cleans up a tightly bounded, non-production Pixera demo gallery
 * inside the isolated `pixera_demo` environment without modifying dev/sandbox state.
 */
final class DemoGalleryLifecycleService
{
    private const array BLOCKED_LEGACY_COLLECTIONS = [
        'pixera-test-event-001',
        'pixera-g5-col-85269672',
    ];

    public function __construct(
        private readonly AssetRegistrationRepository $assets,
        private readonly PrivateThumbnailService $thumbnails,
        private readonly FaceImagePreparationService $imagePreparer,
        private readonly FaceIndexingService $indexingService,
        private readonly FaceCollectionManager $collectionManager,
        private readonly FaceRecognitionProvider $provider,
        private readonly ProviderUsageRepository $usage,
        private readonly EloquentGalleryAccess $galleryAccess,
        private readonly PhysicalFileCleanupService $cleanup,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function prepare(
        string $ownerEmail,
        string $ownerName,
        string $ownerPassword,
        string $manifestRelativePath = 'demo-fixtures/manifest.json',
        int $expiryHours = 36,
    ): array {
        $this->assertIsolatedRuntime('demo');
        app(BiometricApprovalPolicy::class)->assertBiometricExecutionApproved(true);

        $configuredAgencyId = trim((string) config('face_recognition.sandbox.agency_id', ''));
        $configuredGalleryId = trim((string) config('face_recognition.sandbox.gallery_id', ''));
        $collectionId = trim((string) config('face_recognition.sandbox.disposable_collection', ''));

        if (! Str::isUuid($configuredAgencyId) || ! Str::isUuid($configuredGalleryId)) {
            throw new BiometricAuthorizationException('Demo sandbox agency_id and gallery_id must be valid UUIDs.');
        }

        if ($collectionId === '' || in_array($collectionId, self::BLOCKED_LEGACY_COLLECTIONS, true) || ! str_starts_with($collectionId, 'pixera-demo-')) {
            throw new BiometricAuthorizationException('Demo collection identifier must use an unused pixera-demo-* disposable name.');
        }

        $manifestFullPath = Storage::disk('local')->path($manifestRelativePath);
        if (! is_file($manifestFullPath)) {
            throw new RuntimeException('Demo fixture manifest file was not found.');
        }

        $manifest = json_decode((string) file_get_contents($manifestFullPath), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ! is_array($manifest['gallery_photos'] ?? null)) {
            throw new RuntimeException('Demo fixture manifest structure is invalid.');
        }

        $sandboxGuard = app(BoundedSandboxGuard::class);
        $fixturesBaseDir = dirname($manifestRelativePath);
        $validatedPhotos = [];

        foreach ($manifest['gallery_photos'] as $entry) {
            if (! is_array($entry)) {
                throw new RuntimeException('Invalid gallery photo entry in demo manifest.');
            }
            $relative = $fixturesBaseDir.'/'.ltrim((string) ($entry['file'] ?? ''), '/');
            $full = Storage::disk('local')->path($relative);
            if (! is_file($full)) {
                throw new RuntimeException("Demo fixture file missing: {$relative}");
            }
            $actualSha = hash_file('sha256', $full) ?: '';
            $expectedSha = strtolower((string) ($entry['sha256'] ?? ''));
            if ($expectedSha === '' || ! hash_equals($expectedSha, $actualSha)) {
                throw new RuntimeException("Demo fixture checksum mismatch for {$relative}");
            }
            $sandboxGuard->assertSyntheticImageAllowed($actualSha, $actualSha);

            $validatedPhotos[] = [
                'key' => (string) ($entry['key'] ?? 'photo'),
                'relative_source' => $relative,
                'full_path' => $full,
                'filename' => basename($full),
                'sha256' => $actualSha,
                'bytes' => (int) filesize($full),
            ];
        }

        [$user, $agencyId] = $this->ensureDemoAgencyAndOwner(
            configuredAgencyId: $configuredAgencyId,
            ownerEmail: $ownerEmail,
            ownerName: $ownerName,
            ownerPassword: $ownerPassword,
        );

        $gallery = $this->ensureDemoGalleries($agencyId, $configuredGalleryId, $expiryHours);

        $this->usage->upsertMonthlyQuota(
            agencyId: $agencyId,
            provider: $this->provider->providerName(),
            billingPeriod: CarbonImmutable::now('UTC')->format('Y-m'),
            monthlyIndexLimit: BoundedSandboxGuard::HARD_MAX_INDEXING_CALLS,
            monthlySearchLimit: 2 * BoundedSandboxGuard::HARD_MAX_SEARCH_CALLS,
            monthlyCreditLimit: BoundedSandboxGuard::HARD_MAX_CREDITS,
        );

        $assetIds = [];
        $indexResults = [];
        $totalCredits = 0;

        foreach ($validatedPhotos as $idx => $photo) {
            $bytes = (string) file_get_contents($photo['full_path']);
            $targetRelative = "private-media/agencies/{$agencyId}/galleries/{$gallery->id}/{$photo['filename']}";
            Storage::disk('local')->put($targetRelative, $bytes);

            $intent = $this->assets->createOrReuseUploadIntent(
                agencyId: $agencyId,
                galleryId: (string) $gallery->id,
                idempotencyKey: 'demo-seed-'.$photo['key'].'-'.$photo['sha256'],
                originalFilename: $photo['filename'],
                mimeType: 'image/jpeg',
                expectedByteSize: $photo['bytes'],
                expectedChecksum: $photo['sha256'],
                initiatedByUserId: (int) $user->id,
            );

            $asset = $this->assets->finalizeDirectUpload(
                agencyId: $agencyId,
                galleryId: (string) $gallery->id,
                uploadIntentId: (string) $intent->id,
                disk: 'local',
                relativePath: $targetRelative,
                publicationStatus: 'published',
            );
            $asset->forceFill(['sort_order' => $idx + 1])->save();
            $assetIds[] = (string) $asset->id;

            foreach (['thumb_sm', 'thumb_md', 'preview'] as $variant) {
                $this->thumbnails->getOrGenerateVariant($agencyId, (string) $gallery->id, (string) $asset->id, (int) $asset->current_version, $variant);
            }

            $prepared = null;
            try {
                $prepared = $this->imagePreparer->prepareForAsset(
                    agencyId: $agencyId,
                    galleryId: (string) $gallery->id,
                    assetId: (string) $asset->id,
                    expectedAssetVersion: (int) $asset->current_version,
                );

                $operationId = hash('sha256', "demo|{$agencyId}|{$gallery->id}|{$asset->id}|v{$asset->current_version}");
                $outcome = $this->indexingService->indexPreparedAsset(
                    agencyId: $agencyId,
                    galleryId: (string) $gallery->id,
                    assetId: (string) $asset->id,
                    assetVersion: (int) $asset->current_version,
                    operationId: $operationId,
                    preparedImage: $prepared,
                    galleryIndexLimit: 10,
                    workerIdentifier: 'demo:prepare-gallery',
                    useSandboxTestCollection: true,
                );

                $totalCredits += $outcome->creditsUsed;
                $indexResults[] = [
                    'key' => $photo['key'],
                    'filename' => $photo['filename'],
                    'asset_id' => (string) $asset->id,
                    'status' => $outcome->status,
                    'detected_faces' => $outcome->detectedFaceCount,
                    'indexed_faces' => $outcome->indexedFaceCount,
                    'credits_used' => $outcome->creditsUsed,
                    'error' => $outcome->errorCode,
                ];
            } finally {
                $this->imagePreparer->cleanupPreparedImage($prepared);
            }
        }

        $grantDetails = $this->ensureDemoGuestGrant($agencyId, $gallery, $expiryHours);

        $runtimeState = [
            'prepared_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            'agency_id' => $agencyId,
            'owner_email' => $user->email,
            'published_gallery_id' => (string) $gallery->id,
            'disposable_collection' => $collectionId,
            'guest_url' => url('/gallery/'.$gallery->id.'?agency_id='.$agencyId),
            'guest_access_credential' => $grantDetails['raw_credential'],
            'guest_grant_id' => $grantDetails['grant_id'],
            'indexed_photos' => $indexResults,
            'total_indexing_credits' => $totalCredits,
        ];

        Storage::disk('local')->put(
            'demo-state/session-credentials.json',
            json_encode($runtimeState, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );

        return [
            'agency_id' => $agencyId,
            'gallery_id' => (string) $gallery->id,
            'collection_id' => $collectionId,
            'photos_processed' => count($indexResults),
            'total_indexing_credits' => $totalCredits,
            'guest_grant_id' => $grantDetails['grant_id'],
            'state_file' => 'storage/app/private-demo/demo-state/session-credentials.json',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function cleanupDemoGallery(): array
    {
        return $this->cleanupDisposableGallery('demo');
    }

    /** @return array<string, int|string> */
    public function cleanupDisposableGallery(string $environment): array
    {
        $this->assertIsolatedRuntime($environment);
        $agencyId = trim((string) config('face_recognition.sandbox.agency_id', ''));
        $galleryId = trim((string) config('face_recognition.sandbox.gallery_id', ''));
        $collection = FaceCollection::query()->where('agency_id', $agencyId)->where('gallery_id', $galleryId)
            ->where('provider', $this->provider->providerName())
            ->where('provider_account_namespace', config('face_recognition.sandbox.account_namespace'))
            ->where('external_collection_id', config('face_recognition.sandbox.disposable_collection'))->sole();
        app(BoundedSandboxGuard::class)->assertDisposableCollectionOwnershipBeforeCleanup($collection);
        $revoked = GalleryGrant::query()->where('agency_id', $agencyId)->where('gallery_id', $galleryId)
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $selfies = TemporarySelfie::query()->where('agency_id', $agencyId)->where('gallery_id', $galleryId);
        (clone $selfies)->whereIn('status', ['staged', 'consumed'])->update(['status' => 'purged', 'physical_cleanup_status' => 'deletion_requested']);
        foreach ((clone $selfies)->distinct()->pluck('subject_id') as $subject) {
            $this->cleanup->purgeSubjectSelfies($agencyId, $galleryId, $subject);
        }

        return [
            'agency_id' => $agencyId,
            'gallery_id' => $galleryId,
            'grants_revoked' => $revoked,
            'collection_status' => $this->collectionManager->reconcileDisposableDeletion($collection),
            'selfies_cleaned' => $selfies->where('physical_cleanup_status', 'cleanup_verified')->count(),
        ];
    }

    public function prepareSandboxQuota(): void
    {
        $this->assertIsolatedRuntime('sandbox');
        $policy = app(BiometricApprovalPolicy::class);
        $policy->assertBiometricExecutionApproved(true);
        $policy->shouldRunSingleFaceDetection();
        $agency = config('face_recognition.sandbox.agency_id');
        $gallery = config('face_recognition.sandbox.gallery_id');
        if (! Agency::query()->whereKey($agency)->where('status', 'active')->exists()
            || ! Gallery::query()->whereKey($gallery)->where('agency_id', $agency)->where('status', 'published')
                ->where('face_recognition_enabled', true)->where('biometric_indexing_authorized', true)->exists()) {
            throw new BiometricAuthorizationException('An authorized sandbox gallery is required.');
        }

        $limits = [
            'monthly_index_limit' => (int) config('face_recognition.sandbox.max_indexing_calls'),
            'monthly_search_limit' => 2 * (int) config('face_recognition.sandbox.max_search_calls'),
            'monthly_credit_limit' => (int) config('face_recognition.sandbox.max_credits'),
        ];
        $quota = AgencyFaceQuota::query()->firstOrCreate([
            'agency_id' => $agency,
            'provider' => $this->provider->providerName(),
            'billing_period' => now('UTC')->format('Y-m'),
        ], $limits);
        foreach ($limits as $field => $limit) {
            if ((int) $quota->{$field} !== $limit) {
                throw new BiometricAuthorizationException('Existing quota differs from the proposal. No limits were changed.');
            }
        }
    }

    private function assertIsolatedRuntime(string $environment): void
    {
        $central = config('database.default');
        if (! in_array($environment, ['demo', 'sandbox'], true) || ! app()->environment($environment)
            || config('database.connections.pgsql.database') !== 'pixera_'.$environment
            || ! is_string($central) || $central === 'tenant'
            || DB::connection($central)->getDriverName() !== 'pgsql'
            || DB::connection($central)->getDatabaseName() !== 'pixera_'.$environment) {
            throw new BiometricAuthorizationException('An isolated demo or sandbox PostgreSQL database is required.');
        }

        if (DB::tenantEnabled()) {
            $context = app(TenantContext::class);
            if (config('tenancy.central_connection') !== $central || ! $context->hasServiceScope()
                || $context->agency() !== config('face_recognition.sandbox.agency_id')) {
                throw new BiometricAuthorizationException('A matching sandbox tenant selection is required.');
            }
            $context->assertReady();
        }
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function ensureDemoAgencyAndOwner(
        string $configuredAgencyId,
        string $ownerEmail,
        string $ownerName,
        string $ownerPassword,
    ): array {
        return DB::transaction(function () use ($configuredAgencyId, $ownerEmail, $ownerName, $ownerPassword): array {
            $canonicalEmail = IdentityEmails::canonical($ownerEmail);
            $user = User::query()->where('email', $canonicalEmail)->first();
            if ($user === null) {
                $user = User::create([
                    'name' => $ownerName,
                    'email' => $canonicalEmail,
                    'password' => $ownerPassword,
                ]);
            }

            $user->forceFill([
                'name' => $ownerName,
                'email_verified_at' => $user->email_verified_at ?? CarbonImmutable::now('UTC'),
                'password' => Hash::make($ownerPassword),
            ])->save();

            $agency = Agency::query()->find($configuredAgencyId);
            if ($agency === null) {
                $agency = new Agency([
                    'name' => 'Pixera Showcase Studio',
                    'status' => 'active',
                    'timezone' => 'Asia/Kolkata',
                    'currency' => 'INR',
                ]);
                $agency->id = $configuredAgencyId;
                $agency->save();
            }

            $membership = AgencyMembership::query()
                ->where('agency_id', $configuredAgencyId)
                ->where('user_id', $user->id)
                ->first();
            if ($membership === null) {
                $membership = AgencyMembership::create([
                    'agency_id' => $configuredAgencyId,
                    'user_id' => $user->id,
                    'status' => 'active',
                ]);
            }

            $role = app(ProvisionRoleTemplates::class)->execute($configuredAgencyId, true, (int) $user->id);
            $membership->roles()->syncWithoutDetaching([$role->id => ['agency_id' => $configuredAgencyId]]);

            IdentityAuditEvent::create([
                'agency_id' => $configuredAgencyId,
                'actor_user_id' => $user->id,
                'event' => 'agency.demo_prepared',
            ]);

            return [$user, $configuredAgencyId];
        });
    }

    private function ensureDemoGalleries(string $agencyId, string $configuredGalleryId, int $expiryHours): Gallery
    {
        $expiresAt = CarbonImmutable::now('UTC')->addHours(max(6, min(72, $expiryHours)));

        $gallery = Gallery::query()->find($configuredGalleryId);
        if ($gallery !== null && $gallery->agency_id !== $agencyId) {
            throw new BiometricAuthorizationException('Demo gallery belongs to another agency.');
        }
        if ($gallery === null) {
            $gallery = new Gallery;
            $gallery->id = $configuredGalleryId;
            $gallery->agency_id = $agencyId;
            $gallery->title = 'Winter Showcase Gala 2026';
            $gallery->slug = 'winter-showcase-gala-2026';
        }

        $gallery->status = 'published';
        $gallery->access_policy = 'link_only';
        $gallery->full_gallery_enabled = true;
        $gallery->face_recognition_enabled = true;
        $gallery->biometric_indexing_authorized = true;
        $gallery->face_indexing_paused = false;
        $gallery->face_index_limit = 10;
        $gallery->download_allowed_default = true;
        $gallery->watermark_required_default = false;
        $gallery->lifecycle_generation = max(1, (int) ($gallery->lifecycle_generation ?? 1));
        $gallery->published_at = $gallery->published_at ?? CarbonImmutable::now('UTC');
        $gallery->expires_at = $expiresAt;
        $gallery->save();

        $draftSlug = 'studio-portraits-draft-preview';
        $draftExists = Gallery::query()->where('agency_id', $agencyId)->where('slug', $draftSlug)->exists();
        if (! $draftExists) {
            Gallery::query()->create([
                'agency_id' => $agencyId,
                'title' => 'Studio Portraits Draft Preview',
                'slug' => $draftSlug,
                'status' => 'draft',
                'access_policy' => 'link_only',
                'full_gallery_enabled' => true,
                'face_recognition_enabled' => false,
                'biometric_indexing_authorized' => false,
                'download_allowed_default' => true,
                'watermark_required_default' => false,
                'lifecycle_generation' => 1,
                'expires_at' => $expiresAt,
            ]);
        }

        return $gallery;
    }

    /**
     * @return array{grant_id: string, raw_credential: string}
     */
    private function ensureDemoGuestGrant(string $agencyId, Gallery $gallery, int $expiryHours): array
    {
        GalleryGrant::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $gallery->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => CarbonImmutable::now('UTC')]);

        $subject = GallerySubject::query()->firstOrCreate(
            [
                'agency_id' => $agencyId,
                'gallery_id' => (string) $gallery->id,
                'subject_type' => 'guest',
                'display_label' => 'VIP Client Demo Guest',
            ],
            [
                'lifecycle_generation' => (int) $gallery->lifecycle_generation,
                'status' => 'active',
            ],
        );

        $rawCredential = 'px_demo_'.bin2hex(random_bytes(16));
        $grant = $this->galleryAccess->issueGuestGrant(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            subjectId: (string) $subject->id,
            rawCapability: $rawCredential,
            allowedMode: 'both',
            downloadAllowed: true,
            watermarkRequired: false,
            expiresAt: CarbonImmutable::now('UTC')->addHours(max(6, min(72, $expiryHours)))->toDateTimeImmutable(),
        );

        return [
            'grant_id' => (string) $grant->id,
            'raw_credential' => $rawCredential,
        ];
    }
}
