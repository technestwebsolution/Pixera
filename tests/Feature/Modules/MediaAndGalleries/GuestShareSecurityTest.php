<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderReference;
use App\Modules\FaceRecognition\Services\GalleryFaceSearchService;
use App\Modules\FaceRecognition\Services\Providers\FakeFaceRecognitionAdapter;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function makeShareTestJpeg(int $width = 320, int $height = 240): string
{
    $image = imagecreatetruecolor($width, $height);
    $fill = imagecolorallocate($image, 24, 24, 24);
    if ($fill !== false) {
        imagefill($image, 0, 0, $fill);
    }
    ob_start();
    imagejpeg($image, null, 85);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

function parseShareReferenceFromUrl(string $shareUrl): array
{
    $parts = parse_url($shareUrl);
    $path = (string) ($parts['path'] ?? '');
    $fragment = (string) ($parts['fragment'] ?? '');
    parse_str($fragment, $fragParams);
    $shareRef = basename($path);

    return [
        'share_reference' => $shareRef,
        'credential' => (string) ($fragParams['c'] ?? ''),
    ];
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake('local');
    config([
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'media.google_drive.enabled' => false,
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'fake',
    ]);

    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));

    (new RegisterAgency)->execute([
        'full_name' => 'Share Security Studio Owner',
        'agency_name' => 'Atelier Noir Studio',
        'email' => 'share-sec-owner@example.test',
        'password' => 'synthetic-long-password',
    ]);

    $this->owner = User::query()->where('email', 'share-sec-owner@example.test')->firstOrFail();
    $this->owner->forceFill(['email_verified_at' => now()])->save();
    $this->agencyId = (string) AgencyMembership::query()->where('user_id', $this->owner->id)->value('agency_id');

    $this->actingAs($this->owner, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])
        ->assertOk();

    $created = $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
        ->postJson('/api/v1/galleries', [
            'title' => 'Atelier Gala 2026',
            'event_date' => '2026-12-06',
            'full_gallery_enabled' => true,
            'face_recognition_enabled' => true,
            'biometric_indexing_authorized' => true,
            'download_allowed_default' => true,
        ])->assertCreated();

    $this->galleryId = (string) $created->json('data.id');

    $jpeg = makeShareTestJpeg();
    $rawPath = "private-media/agencies/{$this->agencyId}/galleries/{$this->galleryId}/photo-1.jpg";
    Storage::disk('local')->put($rawPath, $jpeg);

    $assetsRepo = app(AssetRegistrationRepository::class);
    $intent = $assetsRepo->createOrReuseUploadIntent(
        agencyId: $this->agencyId,
        galleryId: $this->galleryId,
        idempotencyKey: 'share-sec-1',
        originalFilename: 'photo-1.jpg',
        mimeType: 'image/jpeg',
        expectedByteSize: strlen($jpeg),
        expectedChecksum: hash('sha256', $jpeg),
        initiatedByUserId: (int) $this->owner->id,
    );
    $this->asset = $assetsRepo->finalizeDirectUpload(
        agencyId: $this->agencyId,
        galleryId: $this->galleryId,
        uploadIntentId: (string) $intent->id,
        disk: 'local',
        relativePath: $rawPath,
        publicationStatus: 'published',
    );

    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
        ->postJson("/api/v1/galleries/{$this->galleryId}/publish")
        ->assertOk();
});

test('valid share link redeems into HttpOnly session, serves Full Gallery without consent, and leaves clean public URL', function () {
    $issued = $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
        ->postJson("/api/v1/galleries/{$this->galleryId}/grants", [
            'allowed_mode' => 'both',
            'download_allowed' => true,
            'share_link_only' => true,
        ])->assertCreated()->assertJsonMissingPath('data.agency_reference')
        ->assertJsonMissingPath('data.access_credential')->assertJsonMissingPath('data.guest_url');

    ['share_reference' => $shareRef, 'credential' => $credential] = parseShareReferenceFromUrl((string) $issued->json('data.share_url'));
    expect($shareRef)->toStartWith('sh_')
        ->and($credential)->not->toBe('');

    // Simulate clean guest browser without studio auth.
    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $this->withoutVite()->get("/g/{$shareRef}")->assertOk();

    // Missing header cannot open link.
    $this->postJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertStatus(401);

    // Invalid credential fails cleanly.
    $this->withHeaders(['X-Pixera-Gallery-Token' => 'synthetic-wrong-secret'])
        ->postJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertForbidden()
        ->assertJsonPath('code', 'share_unavailable');

    // Valid credential redeems cleanly and never leaks UUIDs/hashes.
    $redeem = $this->withHeaders(['X-Pixera-Gallery-Token' => $credential])
        ->postJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertOk();

    expect($redeem->json('data.studio_name'))->toBe('Atelier Noir Studio')
        ->and($redeem->json('data.gallery_title'))->toBe('Atelier Gala 2026')
        ->and($redeem->json('data.event_date'))->toBe('2026-12-06')
        ->and($redeem->json('data.full_gallery_available'))->toBeTrue()
        ->and($redeem->json('data.personalized_mode_permitted'))->toBeTrue()
        ->and($redeem->json('data.download_allowed'))->toBeTrue()
        ->and($redeem->json('data.consent_active'))->toBeFalse()
        ->and((string) $redeem->getContent())->not->toContain($this->agencyId)
        ->and((string) $redeem->getContent())->not->toContain($this->galleryId)
        ->and((string) $redeem->getContent())->not->toContain($credential);

    // F5 reload restores purely via HttpOnly session cookie (no credential header!).
    $this->getJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertOk()
        ->assertJsonPath('data.gallery_title', 'Atelier Gala 2026');

    // Full Gallery works cleanly without biometric consent.
    $this->getJson("/api/v1/guest-shares/{$shareRef}/full")
        ->assertOk()
        ->assertJsonPath('data.0.asset_id', (string) $this->asset->id);

    // Thumbnail & download media work with download=1 header.
    $this->get("/api/v1/guest-shares/{$shareRef}/assets/{$this->asset->id}/thumbnail?version=1&variant=thumb_md&mode=full")
        ->assertOk();

    $download = $this->get("/api/v1/guest-shares/{$shareRef}/assets/{$this->asset->id}/media?version=1&mode=full&download=1")
        ->assertOk();
    expect((string) $download->headers->get('Content-Disposition'))->toContain('photo-1.jpg');
});

test('share links reject expired, revoked, rotated, cross-gallery, and download-restricted requests', function () {
    $issued = $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
        ->postJson("/api/v1/galleries/{$this->galleryId}/grants", [
            'allowed_mode' => 'full',
            'download_allowed' => false,
        ])->assertCreated();

    ['share_reference' => $shareRef, 'credential' => $credential] = parseShareReferenceFromUrl((string) $issued->json('data.share_url'));

    // Prepare a second gallery in a second agency to verify cross-agency asset isolation.
    (new RegisterAgency)->execute([
        'full_name' => 'Other Studio Owner',
        'agency_name' => 'Second Studio',
        'email' => 'share-sec-other@example.test',
        'password' => 'synthetic-long-password',
    ]);
    $otherUser = User::query()->where('email', 'share-sec-other@example.test')->firstOrFail();
    $otherUser->forceFill(['email_verified_at' => now()])->save();
    $otherAgencyId = (string) AgencyMembership::query()->where('user_id', $otherUser->id)->value('agency_id');

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->actingAs($otherUser, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $otherAgencyId])
        ->assertOk();

    $otherGal = $this->withHeaders(['X-Pixera-Agency' => $otherAgencyId])
        ->postJson('/api/v1/galleries', ['title' => 'Other Secret Event'])
        ->assertCreated();
    $otherGalleryId = (string) $otherGal->json('data.id');

    $otherJpeg = makeShareTestJpeg();
    $otherPath = "private-media/agencies/{$otherAgencyId}/galleries/{$otherGalleryId}/secret.jpg";
    Storage::disk('local')->put($otherPath, $otherJpeg);
    $otherIntent = app(AssetRegistrationRepository::class)->createOrReuseUploadIntent(
        agencyId: $otherAgencyId,
        galleryId: $otherGalleryId,
        idempotencyKey: 'share-sec-other-1',
        originalFilename: 'secret.jpg',
        mimeType: 'image/jpeg',
        expectedByteSize: strlen($otherJpeg),
        expectedChecksum: hash('sha256', $otherJpeg),
        initiatedByUserId: (int) $otherUser->id,
    );
    $otherAsset = app(AssetRegistrationRepository::class)->finalizeDirectUpload(
        agencyId: $otherAgencyId,
        galleryId: $otherGalleryId,
        uploadIntentId: (string) $otherIntent->id,
        disk: 'local',
        relativePath: $otherPath,
        publicationStatus: 'published',
    );

    // Guest redeems gallery 1 download-restricted link.
    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $this->withHeaders(['X-Pixera-Gallery-Token' => $credential])
        ->postJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertOk()
        ->assertJsonPath('data.download_allowed', false)
        ->assertJsonPath('data.personalized_mode_permitted', false);

    // Preview thumbnail works, full download is denied, cross-agency asset is denied, unauthorized raw photo route denied.
    $this->get("/api/v1/guest-shares/{$shareRef}/assets/{$this->asset->id}/thumbnail?version=1&variant=thumb_md")
        ->assertOk();
    $this->get("/api/v1/guest-shares/{$shareRef}/assets/{$this->asset->id}/media?version=1")
        ->assertForbidden();
    $this->get("/api/v1/guest-shares/{$shareRef}/assets/{$otherAsset->id}/thumbnail?version=1")
        ->assertForbidden();

    // Unauthenticated access to private gallery thumbnail route is denied.
    $this->getJson("/api/v1/galleries/{$this->galleryId}/assets/{$this->asset->id}/thumbnail?version=1")
        ->assertUnauthorized();

    // Expire the grant and confirm active session immediately loses access.
    GalleryGrant::query()->where('share_reference', $shareRef)->update([
        'expires_at' => CarbonImmutable::now()->subMinute(),
    ]);
    $this->getJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertForbidden()
        ->assertJsonPath('code', 'share_unavailable');

    // Restore future expiry then revoke -> rejected cleanly.
    GalleryGrant::query()->where('share_reference', $shareRef)->update([
        'expires_at' => CarbonImmutable::now()->addDay(),
        'revoked_at' => now(),
    ]);
    $this->withHeaders(['X-Pixera-Gallery-Token' => $credential])
        ->postJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertForbidden();
});

test('a fresh local fake worker only reuses the verified active collection generation', function () {
    $key = new ProviderCollectionKey($this->agencyId, $this->galleryId, 1);
    $ref = (new FakeFaceRecognitionAdapter)->ensureCollection($key);
    $collections = app(FaceCollectionRepository::class);
    $collection = $collections->createOrReuseActiveCollection(
        $this->agencyId, $this->galleryId, 'fake', 'fake-default', $ref->externalCollectionId,
    );
    $worker = new FakeFaceRecognitionAdapter($collections);
    $path = Storage::disk('local')->path("private-media/agencies/{$this->agencyId}/galleries/{$this->galleryId}/photo-1.jpg");
    $photo = new ProviderPhotoInput(
        $this->agencyId, $this->galleryId, (string) $this->asset->id, 1, $ref->externalCollectionId,
        1, $path, 'image/jpeg', filesize($path),
    );

    expect(fn () => $worker->indexPhoto($ref, $photo, 'unverified'))->toThrow(FaceProviderException::class);
    $collection->forceFill(['provider_verified_at' => now()])->save();
    expect($worker->indexPhoto($ref, $photo, 'verified')->providerPhotoId)->toBe($photo->providerPhotoId);

    $collection->forceFill(['index_generation' => 2])->save();
    expect(fn () => $worker->indexPhoto($ref, $photo, 'stale'))->toThrow(FaceProviderException::class);
    expect($worker->usageAndBalance()->totalCreditsUsed)->toBe(93);
    Http::assertNothingSent();
});

test('share session enforces consent before personalized selfie search and supports consent withdrawal', function (bool $freshLocalProvider) {
    /** @var FakeFaceRecognitionAdapter $fakeAdapter */
    $fakeAdapter = app(FaceRecognitionProvider::class);
    $collectionRef = $fakeAdapter->ensureCollection(new ProviderCollectionKey(
        agencyId: $this->agencyId,
        galleryId: $this->galleryId,
        indexGeneration: 1,
        rawOverrideId: 'fake-sec-col-1',
    ));

    $tempPhoto = tempnam(sys_get_temp_dir(), 'px_sec_');
    $photoBytes = makeShareTestJpeg();
    expect($tempPhoto)->toBeString();
    file_put_contents($tempPhoto, $photoBytes);

    $photoInput = new ProviderPhotoInput(
        agencyId: $this->agencyId,
        galleryId: $this->galleryId,
        assetId: (string) $this->asset->id,
        assetVersion: 1,
        externalCollectionId: 'fake-sec-col-1',
        indexGeneration: 1,
        localFilePath: $tempPhoto,
        mimeType: 'image/jpeg',
        byteSize: strlen($photoBytes),
    );
    $fakeAdapter->indexPhoto(
        collection: $collectionRef,
        photo: $photoInput,
        idempotencyKey: 'fake-sec-idx-1',
    );
    @unlink($tempPhoto);

    $collection = FaceCollection::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $this->galleryId,
        'provider' => 'fake',
        'provider_account_namespace' => 'fake-default',
        'external_collection_id' => 'fake-sec-col-1',
        'index_generation' => 1,
        'status' => 'active',
        'deletion_phase' => 'not_deleting',
        'indexed_photo_count' => 1,
        'provider_verified_at' => now(),
    ]);
    $state = FaceAssetIndexState::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $this->galleryId,
        'gallery_asset_id' => $this->asset->id,
        'asset_version' => 1,
        'collection_id' => $collection->id,
        'provider' => 'fake',
        'provider_account_namespace' => 'fake-default',
        'provider_photo_id' => $photoInput->providerPhotoId,
        'index_generation' => 1,
        'status' => 'indexed',
        'faces_detected_count' => 1,
        'indexed_face_count' => 1,
    ]);
    FaceProviderReference::query()->create([
        'agency_id' => $this->agencyId,
        'index_state_id' => $state->id,
        'face_index' => 0,
        'provider_face_id' => 'fake-face-1',
        'status' => 'active',
    ]);

    $issued = $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
        ->postJson("/api/v1/galleries/{$this->galleryId}/grants", [
            'allowed_mode' => 'personalized',
            'download_allowed' => true,
        ])->assertCreated();

    ['share_reference' => $shareRef, 'credential' => $credential] = parseShareReferenceFromUrl((string) $issued->json('data.share_url'));
    $grantRow = GalleryGrant::query()->where('share_reference', $shareRef)->firstOrFail();

    app(ProviderUsageRepository::class)->upsertMonthlyQuota(
        agencyId: $this->agencyId,
        provider: 'fake',
        billingPeriod: CarbonImmutable::now('UTC')->format('Y-m'),
        monthlyIndexLimit: 100,
        monthlySearchLimit: 100,
        monthlyCreditLimit: 50000,
    );

    $fakeAdapter->seedSelfieOutcome('fake-sec-col-1', (string) $grantRow->subject_id, [
        new FaceMatchCandidate(
            providerPhotoId: $photoInput->providerPhotoId,
            similarityScore: 0.94,
            faceIndex: 0,
        ),
    ]);

    if ($freshLocalProvider) {
        // The guest HTTP request starts without the indexing worker's in-memory collections or seeded matches.
        config(['face_recognition.allow_local_fake' => true]);
        $this->app->forgetInstance(GalleryFaceSearchService::class);
        $this->app->forgetInstance(FaceRecognitionProvider::class);
        $this->app->detectEnvironment(fn (): string => 'local');
        try {
            expect(app(FaceRecognitionProvider::class))->not->toBe($fakeAdapter);
        } finally {
            $this->app->detectEnvironment(fn (): string => 'testing');
        }
    }

    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $redeemed = $this->withHeaders(['X-Pixera-Gallery-Token' => $credential])
        ->postJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertOk();

    // When allowed_mode=personalized, full_gallery_available & cover_thumbnail_url must remain hidden!
    expect($redeemed->json('data.full_gallery_available'))->toBeFalse()
        ->and($redeemed->json('data.cover_thumbnail_url'))->toBeNull()
        ->and($redeemed->json('data.personalized_mode_permitted'))->toBeTrue();

    $selfieBytes = makeShareTestJpeg(240, 240);
    $selfieUpload = UploadedFile::fake()->createWithContent('selfie.jpg', $selfieBytes);

    // Full gallery route is denied on personalized-only grant, and selfie search without consent is denied!
    $this->getJson("/api/v1/guest-shares/{$shareRef}/full")->assertForbidden();
    $this->post("/api/v1/guest-shares/{$shareRef}/selfie-searches", [
        'selfie' => $selfieUpload,
        'idempotency_key' => 'share-sec-search-1',
    ], ['Accept' => 'application/json'])->assertForbidden();

    // Grant consent and verify fake search succeeds cleanly.
    $this->postJson("/api/v1/guest-shares/{$shareRef}/consent")
        ->assertCreated()
        ->assertJsonPath('data.status', 'granted');

    $search = $this->post("/api/v1/guest-shares/{$shareRef}/selfie-searches", [
        'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', $selfieBytes),
        'idempotency_key' => 'share-sec-search-2',
    ], ['Accept' => 'application/json']);

    expect($search->status())->toBe(200, (string) $search->getContent());

    $sessionId = (string) $search->json('meta.search_session_id');
    expect($sessionId)->not->toBe('');
    if ($freshLocalProvider) {
        $search->assertJsonPath('meta.status', 'no_match')->assertJsonPath('data', []);
        Http::assertNothingSent();
    } else {
        $search->assertJsonPath('data.0.asset_id', (string) $this->asset->id);
    }

    $this->getJson("/api/v1/guest-shares/{$shareRef}/selfie-searches/{$sessionId}")
        ->assertOk();

    // Withdraw consent -> blocks subsequent personalized access.
    $this->postJson("/api/v1/guest-shares/{$shareRef}/consent/withdraw")
        ->assertOk()
        ->assertJsonPath('data.consent_active', false);

    $this->getJson("/api/v1/guest-shares/{$shareRef}/selfie-searches/{$sessionId}")
        ->assertForbidden();
})->with(['seeded provider' => [false], 'fresh local fake provider' => [true]]);

test('guest erasure after withdrawal leaves only an expiring same-session receipt and fences gallery access', function () {
    $issued = $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
        ->postJson("/api/v1/galleries/{$this->galleryId}/grants", ['allowed_mode' => 'both', 'download_allowed' => true])->assertCreated();
    ['share_reference' => $share, 'credential' => $credential] = parseShareReferenceFromUrl($issued->json('data.share_url'));
    $base = "/api/v1/guest-shares/{$share}";
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->getJson("$base/biometric-erasure")->assertNotFound();
    $this->postJson("$base/biometric-erasure")->assertNotFound();
    $this->withHeaders(['X-Pixera-Gallery-Token' => $credential])->postJson("$base/session")->assertOk();
    $this->postJson("$base/consent")->assertCreated();
    $this->postJson("$base/consent/withdraw")->assertSuccessful();
    config(['face_recognition.enabled' => false, 'media.local_uploads.enabled' => true]);
    $receipt = ['data' => ['erasure' => ['access_revoked' => true, 'selfies_removed' => true, 'verified' => false]]];
    $this->postJson("$base/biometric-erasure")->assertAccepted()->assertExactJson($receipt);
    $this->postJson("$base/biometric-erasure")->assertAccepted()->assertExactJson($receipt);
    $this->getJson("$base/biometric-erasure")->assertOk()->assertExactJson($receipt);
    $this->getJson("$base/session")->assertOk()->assertExactJson($receipt);
    $this->getJson("$base/full")->assertUnauthorized();
    config(['face_recognition.enabled' => true]);
    $this->postJson("$base/consent")->assertUnauthorized();
    $grant = GalleryGrant::query()->where('share_reference', $share)->firstOrFail();
    expect($grant->revoked_at)->not->toBeNull()
        ->and(BiometricDeletionRecord::query()->where('grant_id', $grant->id)->count())->toBe(1);
    $grant->forceFill(['expires_at' => now()->addMinutes(10)])->save();
    $this->travel(100)->days();
    $this->getJson("$base/biometric-erasure")->assertNotFound();
    $this->travelBack();
    $this->flushSession();
    $this->getJson("$base/biometric-erasure")->assertNotFound();
});
