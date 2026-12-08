<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function makeMvpJpeg(int $width = 320, int $height = 240): string
{
    $image = imagecreatetruecolor($width, $height);
    $fill = imagecolorallocate($image, 36, 36, 36);
    if ($fill !== false) {
        imagefill($image, 0, 0, $fill);
    }
    ob_start();
    imagejpeg($image, null, 85);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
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
        'full_name' => 'Synthetic Studio Owner',
        'agency_name' => 'Synthetic Demo Studio',
        'email' => 'gallery-mvp-owner@example.test',
        'password' => 'synthetic-long-password',
    ]);

    $this->owner = User::query()->where('email', 'gallery-mvp-owner@example.test')->firstOrFail();
    $this->owner->forceFill(['email_verified_at' => now()])->save();
    $this->agencyId = (string) AgencyMembership::query()->where('user_id', $this->owner->id)->value('agency_id');

    $this->actingAs($this->owner, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])
        ->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId]);
});

test('photographer galleries API creates, configures, publishes, streams private thumbnails, issues and revokes guest grants', function () {
    $created = $this->postJson('/api/v1/galleries', [
        'title' => 'Synthetic Showcase Event',
        'event_date' => '2026-12-06',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
        'download_allowed_default' => true,
    ])->assertCreated();

    $galleryId = (string) $created->json('data.id');
    expect($galleryId)->not->toBe('')
        ->and($created->json('data.status'))->toBe('draft')
        ->and($created->json('data.event_date'))->toBe('2026-12-06')
        ->and($created->json('data.watermark_required_default'))->toBeFalse();

    $jpeg = makeMvpJpeg();
    $checksum = hash('sha256', $jpeg);
    $rawPath = "private-media/agencies/{$this->agencyId}/galleries/{$galleryId}/showcase-01.jpg";
    Storage::disk('local')->put($rawPath, $jpeg);

    $assetsRepo = app(AssetRegistrationRepository::class);
    $intent = $assetsRepo->createOrReuseUploadIntent(
        agencyId: $this->agencyId,
        galleryId: $galleryId,
        idempotencyKey: 'mvp-test-1',
        originalFilename: 'showcase-01.jpg',
        mimeType: 'image/jpeg',
        expectedByteSize: strlen($jpeg),
        expectedChecksum: $checksum,
        initiatedByUserId: (int) $this->owner->id,
    );
    $asset = $assetsRepo->finalizeDirectUpload(
        agencyId: $this->agencyId,
        galleryId: $galleryId,
        uploadIntentId: (string) $intent->id,
        disk: 'local',
        relativePath: $rawPath,
        publicationStatus: 'published',
    );

    $this->patchJson("/api/v1/galleries/{$galleryId}", [
        'title' => 'Synthetic Showcase Live',
    ])->assertOk()->assertJsonPath('data.title', 'Synthetic Showcase Live');

    $this->postJson("/api/v1/galleries/{$galleryId}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', 'published');

    $listRes = $this->getJson('/api/v1/galleries?status=published&search=Showcase')->assertOk();
    expect($listRes->json('data.0.id'))->toBe($galleryId)
        ->and($listRes->json('data.0.photo_count'))->toBe(1)
        ->and($listRes->json('data.0.face_indexing.eligible_photos'))->toBe(0);

    $missRes = $this->getJson('/api/v1/galleries?search=NoSuchEventMatch')->assertOk();
    expect($missRes->json('data'))->toBe([]);

    $assetsRes = $this->getJson("/api/v1/galleries/{$galleryId}/assets")->assertOk();
    expect($assetsRes->json('data.0.asset_id'))->toBe((string) $asset->id);

    $thumbResponse = $this->get("/api/v1/galleries/{$galleryId}/assets/{$asset->id}/thumbnail?version=1&variant=thumb_md")
        ->assertOk();

    $cacheControl = (string) $thumbResponse->headers->get('Cache-Control');
    expect($cacheControl)->toContain('no-store')
        ->and($cacheControl)->toContain('private');

    $grantRes = $this->postJson("/api/v1/galleries/{$galleryId}/grants", [
        'subject_label' => 'Demo Attendee',
        'allowed_mode' => 'both',
        'download_allowed' => true,
    ])->assertCreated();

    $guestUrl = (string) $grantRes->json('data.guest_url');
    $shareUrl = (string) $grantRes->json('data.share_url');
    $issuedCredential = (string) $grantRes->json('data.access_credential');
    $grantId = (string) $grantRes->json('data.grant.id');

    expect($guestUrl)->toContain("/gallery/{$galleryId}")
        ->and($guestUrl)->not->toContain('token')
        ->and($guestUrl)->not->toContain($issuedCredential)
        ->and($shareUrl)->toContain('/g/sh_')
        ->and($shareUrl)->toContain('#c='.$issuedCredential)
        ->and($grantRes->json('data.grant.watermark_required'))->toBeFalse();

    $rotated = $this->postJson("/api/v1/galleries/{$galleryId}/share-link/rotate", [
        'allowed_mode' => 'personalized',
        'download_allowed' => false,
    ])->assertCreated();

    expect((string) $rotated->json('data.share_url'))->not->toBe($shareUrl)
        ->and((string) $rotated->json('data.grant.allowed_mode'))->toBe('personalized');

    // Confirm previous grant is automatically revoked when rotating.
    $detailAfterRotate = $this->getJson("/api/v1/galleries/{$galleryId}")->assertOk();
    $oldGrant = collect($detailAfterRotate->json('data.grants'))->firstWhere('id', $grantId);
    expect($oldGrant['status'] ?? null)->toBe('revoked');

    $this->withoutVite()->get("/galleries/{$galleryId}")->assertOk();
    $this->withoutVite()->get('/galleries')->assertOk();

    $rotatedId = (string) $rotated->json('data.grant.id');
    $this->deleteJson("/api/v1/galleries/{$galleryId}/grants/{$rotatedId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'revoked');
});

test('galleries routes enforce permission boundaries and strict cross-tenant isolation', function () {
    $created = $this->postJson('/api/v1/galleries', [
        'title' => 'Agency One Gallery',
    ])->assertCreated();
    $galleryOneId = (string) $created->json('data.id');

    $restrictedUser = User::factory()->create();
    $restrictedMember = AgencyMembership::query()->create([
        'agency_id' => $this->agencyId,
        'user_id' => $restrictedUser->id,
        'status' => 'active',
        'onboarding_status' => 'ready',
    ]);
    $viewerRole = AgencyRole::query()->create([
        'agency_id' => $this->agencyId,
        'name' => 'Dashboard Only '.Str::random(5),
        'status' => 'active',
    ]);
    $viewerRole->permissions()->attach(['dashboard.view' => ['agency_id' => $this->agencyId]]);
    $restrictedMember->roles()->attach($viewerRole->id, ['agency_id' => $this->agencyId]);

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->actingAs($restrictedUser, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])
        ->assertOk();

    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
        ->getJson('/api/v1/galleries')
        ->assertForbidden();

    (new RegisterAgency)->execute([
        'full_name' => 'Synthetic Other Owner',
        'agency_name' => 'Synthetic Second Studio',
        'email' => 'gallery-mvp-other@example.test',
        'password' => 'synthetic-long-password',
    ]);
    $otherOwner = User::query()->where('email', 'gallery-mvp-other@example.test')->firstOrFail();
    $otherOwner->forceFill(['email_verified_at' => now()])->save();
    $otherAgencyId = (string) AgencyMembership::query()->where('user_id', $otherOwner->id)->value('agency_id');

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->actingAs($otherOwner, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $otherAgencyId])
        ->assertOk();

    $this->withHeaders(['X-Pixera-Agency' => $otherAgencyId])
        ->getJson("/api/v1/galleries/{$galleryOneId}")
        ->assertNotFound();

    $this->withHeaders(['X-Pixera-Agency' => $otherAgencyId])
        ->postJson("/api/v1/galleries/{$galleryOneId}/publish")
        ->assertNotFound();
});

test('galleries API remains functional in local environment when face recognition is disabled', function () {
    config([
        'face_recognition.enabled' => false,
        'face_recognition.provider' => 'sightradar',
        'face_recognition.allow_local_fake' => false,
    ]);

    $this->app->detectEnvironment(fn (): string => 'local');
    try {
        $this->get('/sanctum/csrf-cookie')->assertNoContent();

        $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
            ->getJson('/api/v1/galleries')
            ->assertOk();

        $created = $this->withHeaders([
            'X-Pixera-Agency' => $this->agencyId,
            'X-CSRF-TOKEN' => csrf_token(),
        ])
            ->postJson('/api/v1/galleries', ['title' => 'Local No-Face Event'])
            ->assertCreated();

        $gid = (string) $created->json('data.id');
        $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
            ->getJson("/api/v1/galleries/{$gid}")
            ->assertOk()
            ->assertJsonPath('data.face_recognition_module_enabled', false);

        $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
            ->getJson("/api/v1/galleries/{$gid}/assets")
            ->assertOk();
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});
