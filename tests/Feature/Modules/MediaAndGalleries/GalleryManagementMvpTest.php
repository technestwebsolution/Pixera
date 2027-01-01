<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Bookings\Services\ProjectCreation;
use App\Modules\CRM\Services\ClientWrites;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
        'media.local_uploads.enabled' => true,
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
        $recognitionQueries = [];
        DB::listen(function ($query) use (&$recognitionQueries): void {
            if (preg_match('/from ["`]*(face_collections|face_asset_index_states)/i', $query->sql)) {
                $recognitionQueries[] = $query->sql;
            }
        });
        $this->getJson('/api/v1/galleries')->assertOk();
        $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
            ->getJson("/api/v1/galleries/{$gid}")
            ->assertOk()
            ->assertJsonPath('data.face_recognition_module_enabled', false);

        $this->withHeaders(['X-Pixera-Agency' => $this->agencyId])
            ->getJson("/api/v1/galleries/{$gid}/assets")
            ->assertOk();
        expect($recognitionQueries)->toBe([]);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});

test('private local uploads persist without Drive and deduplicate matching retries', function () {
    $gallery = $this->postJson('/api/v1/galleries', ['title' => 'Synthetic private upload gallery'])->assertCreated()->json('data.id');
    $file = UploadedFile::fake()->image('synthetic-local.jpg', 320, 240);
    $key = (string) Str::uuid();
    $id = $this->postJson('/api/v1/galleries/'.$gallery.'/local-uploads', ['request_key' => $key, 'file' => $file])->assertCreated()->assertJsonMissingPath('data.private_storage_path')->json('data.id');
    $this->postJson('/api/v1/galleries/'.$gallery.'/local-uploads', ['request_key' => $key, 'file' => $file])->assertCreated()->assertJsonPath('data.id', $id);
    $this->postJson('/api/v1/galleries/'.$gallery.'/local-uploads', ['request_key' => $key, 'file' => UploadedFile::fake()->image('changed.jpg')])->assertConflict();
    $this->getJson('/api/v1/galleries/'.$gallery.'/assets')->assertOk()->assertJsonPath('meta.total', 1);
    expect(StorageObject::query()->count())->toBe(1);
    $this->get('/api/v1/galleries/'.$gallery.'/assets/'.$id.'/thumbnail?version=1&variant=thumb_sm')->assertOk();
    Http::assertNothingSent();
});

test('private local uploads reject foreign gallery context and invalid files', function () {
    $gallery = $this->postJson('/api/v1/galleries', ['title' => 'Synthetic upload validation'])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/galleries/'.$gallery.'/local-uploads', ['request_key' => (string) Str::uuid(), 'file' => UploadedFile::fake()->create('not-an-image.txt', 1, 'text/plain')])->assertUnprocessable();
    $this->postJson('/api/v1/galleries/'.Str::uuid().'/local-uploads', ['request_key' => (string) Str::uuid(), 'file' => UploadedFile::fake()->image('synthetic.png')])->assertNotFound();
    $this->withHeader('X-Pixera-Agency', (string) Str::uuid())->postJson('/api/v1/galleries/'.$gallery.'/local-uploads', ['request_key' => (string) Str::uuid(), 'file' => UploadedFile::fake()->image('synthetic.png')])->assertConflict();
});

test('gallery archive preserves photographs and history while restoration never revives guest links', function () {
    $gallery = $this->postJson('/api/v1/galleries', ['title' => 'Synthetic archive gallery'])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/galleries/'.$gallery.'/publish')->assertOk();
    $share = $this->postJson('/api/v1/galleries/'.$gallery.'/grants', ['guest_label' => 'Synthetic guest', 'allowed_mode' => 'full'])->assertCreated();
    $this->postJson('/api/v1/galleries/'.$gallery.'/lifecycle', ['action' => 'archive', 'expected_generation' => 1])->assertOk()->assertJsonPath('data.status', 'archived')->assertJsonPath('data.lifecycle_generation', 2);
    $this->postJson('/api/v1/galleries/'.$gallery.'/publish')->assertConflict();
    $this->postJson('/api/v1/galleries/'.$gallery.'/local-uploads', ['request_key' => (string) Str::uuid(), 'file' => UploadedFile::fake()->image('archived.jpg')])->assertConflict();
    $this->postJson('/api/v1/galleries/'.$gallery.'/lifecycle', ['action' => 'restore', 'expected_generation' => 1])->assertConflict();
    $this->postJson('/api/v1/galleries/'.$gallery.'/lifecycle', ['action' => 'restore', 'expected_generation' => 2])->assertOk()->assertJsonPath('data.status', 'draft');
    expect(DB::table('gallery_grants')->where('gallery_id', $gallery)->whereNull('revoked_at')->count())->toBe(0);
    expect(DB::table('identity_audit_events')->where('target_reference', $gallery)->whereIn('event', ['gallery.archived', 'gallery.restored'])->count())->toBe(2);
});

test('gallery Event links use authoritative scoped Events and reject unknown references', function () {
    config(['bookings.enabled' => true, 'clients.enabled' => true]);
    $role = AgencyRole::query()->where('agency_id', $this->agencyId)->where('is_initial_admin', true)->firstOrFail();
    foreach (['projects.view', 'projects.create', 'clients.view', 'clients.create'] as $permission) {
        DB::table('permissions')->insertOrIgnore(['key' => $permission, 'description' => $permission]);
        DB::table('agency_role_permissions')->insertOrIgnore(['agency_id' => $this->agencyId, 'role_id' => $role->id, 'permission_key' => $permission]);
    }
    $actor = new MemberContext((int) $this->owner->id, $this->agencyId, (string) AgencyMembership::query()->where('user_id', $this->owner->id)->value('id'));
    $client = app(ClientWrites::class)->create($actor, ['name' => 'Synthetic gallery client', 'request_key' => (string) Str::uuid()]);
    $event = app(ProjectCreation::class)->create($actor, ['title' => 'Synthetic gallery Event', 'client_id' => $client, 'request_key' => (string) Str::uuid()]);
    $id = $this->postJson('/api/v1/galleries', ['title' => 'Synthetic Event collection', 'event_id' => $event])->assertCreated()->assertJsonPath('data.event_id', $event)->json('data.id');
    $this->patchJson('/api/v1/galleries/'.$id, ['event_id' => (string) Str::uuid()])->assertNotFound();
    expect(DB::table('galleries')->where('id', $id)->value('event_id'))->toBe($event);
    $this->patchJson('/api/v1/galleries/'.$id, ['event_id' => null])->assertOk();
    expect(DB::table('galleries')->where('id', $id)->value('event_id'))->toBeNull();
});

test('share links created or rotated without expires_in_hours have no gallery expiry', function () {
    $galleryId = $this->postJson('/api/v1/galleries', ['title' => 'No expiry gallery'])
        ->assertCreated()
        ->json('data.id');

    $issued = $this->postJson("/api/v1/galleries/{$galleryId}/grants", [
        'allowed_mode' => 'full',
        'download_allowed' => true,
    ])->assertCreated();
    expect($issued->json('data.grant.expires_at'))->toBeNull();

    $rotated = $this->postJson("/api/v1/galleries/{$galleryId}/share-link/rotate", [
        'allowed_mode' => 'full',
        'download_allowed' => true,
    ])->assertCreated();
    expect($rotated->json('data.grant.expires_at'))->toBeNull();
});

test('creating a gallery with AI selfie search enabled authorizes face indexing automatically', function () {
    $created = $this->postJson('/api/v1/galleries', [
        'title' => 'Auto-authorized AI Gallery',
        'face_recognition_enabled' => true,
    ])->assertCreated();

    expect($created->json('data.face_recognition_enabled'))->toBeTrue()
        ->and($created->json('data.biometric_indexing_authorized'))->toBeTrue();
});

test('manual gallery lock restricts access to agency admins only and blocks guests and non-admin staff', function () {
    $created = $this->postJson('/api/v1/galleries', [
        'title' => 'Lockable Event Gallery',
        'full_gallery_enabled' => true,
    ])->assertCreated();
    $galleryId = (string) $created->json('data.id');
    expect($created->json('data.is_locked'))->toBeFalse()
        ->and($created->json('data.can_lock'))->toBeTrue();

    $this->postJson("/api/v1/galleries/{$galleryId}/publish")->assertOk();
    $share = $this->postJson("/api/v1/galleries/{$galleryId}/grants", [
        'allowed_mode' => 'full',
        'download_allowed' => true,
    ])->assertCreated();
    $shareRef = (string) $share->json('data.share_reference');
    $credential = (string) $share->json('data.access_credential');

    // Create a non-admin staff member who has gallery settings view/update permissions.
    $staffUser = User::factory()->create();
    $staffMember = AgencyMembership::query()->create([
        'agency_id' => $this->agencyId,
        'user_id' => $staffUser->id,
        'status' => 'active',
        'onboarding_status' => 'ready',
    ]);
    $managerRole = AgencyRole::query()->create([
        'agency_id' => $this->agencyId,
        'name' => 'Gallery Manager '.Str::random(5),
        'status' => 'active',
    ]);
    $managerRole->permissions()->attach([
        'dashboard.view' => ['agency_id' => $this->agencyId],
        'agency.settings.view' => ['agency_id' => $this->agencyId],
        'agency.settings.update' => ['agency_id' => $this->agencyId],
    ]);
    $staffMember->roles()->attach($managerRole->id, ['agency_id' => $this->agencyId]);

    // Non-admin staff cannot lock the gallery even with agency.settings.update.
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->actingAs($staffUser, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])
        ->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId]);

    $this->getJson("/api/v1/galleries/{$galleryId}")->assertOk()->assertJsonPath('data.can_lock', false);
    $this->postJson("/api/v1/galleries/{$galleryId}/lock")->assertForbidden();
    $this->patchJson("/api/v1/galleries/{$galleryId}", ['is_locked' => true])->assertForbidden();

    // Owner/Admin locks the gallery.
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])
        ->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId]);

    $this->postJson("/api/v1/galleries/{$galleryId}/lock")
        ->assertOk()
        ->assertJsonPath('data.is_locked', true);

    // Owner/Admin can still list and inspect the locked gallery.
    $this->getJson('/api/v1/galleries')->assertOk()->assertJsonPath('data.0.is_locked', true);
    $this->getJson("/api/v1/galleries/{$galleryId}")->assertOk()->assertJsonPath('data.is_locked', true);

    // Guest share access is immediately blocked while locked.
    $this->withHeaders(['X-Pixera-Gallery-Token' => $credential])
        ->postJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertForbidden()
        ->assertJsonPath('code', 'share_unavailable');

    // Non-admin staff cannot list, view, edit, or unlock the locked gallery.
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->actingAs($staffUser, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])
        ->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId]);

    $this->getJson('/api/v1/galleries')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/galleries/{$galleryId}")->assertForbidden();
    $this->getJson("/api/v1/galleries/{$galleryId}/assets")->assertForbidden();
    $this->patchJson("/api/v1/galleries/{$galleryId}", ['title' => 'Blocked Edit'])->assertForbidden();
    $this->postJson("/api/v1/galleries/{$galleryId}/unlock")->assertForbidden();

    // Owner/Admin unlocks the gallery and guest + staff access resumes.
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])
        ->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId]);

    $this->postJson("/api/v1/galleries/{$galleryId}/unlock")
        ->assertOk()
        ->assertJsonPath('data.is_locked', false);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $credential])
        ->postJson("/api/v1/guest-shares/{$shareRef}/session")
        ->assertOk();
});

test('gallery expiry denies new and existing guest sessions and hides metadata at the boundary', function (): void {
    $this->freezeSecond();
    $id = $this->postJson('/api/v1/galleries', ['title' => 'Temporary gallery', 'full_gallery_enabled' => true])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/galleries/{$id}/publish")->assertOk();
    $share = $this->postJson("/api/v1/galleries/{$id}/grants", ['allowed_mode' => 'full'])->assertCreated()->json('data');
    $end = now()->addMinute();
    DB::table('galleries')->where('id', $id)->update(['expires_at' => $end]);
    $access = app(GalleryAccess::class);
    expect($access->authorizedGalleryMetadata($this->agencyId, $id)['expires_at'])->toBe($end->toIso8601String());
    $uri = '/api/v1/guest-shares/'.$share['share_reference'].'/session';
    $this->withHeader('X-Pixera-Gallery-Token', $share['access_credential'])->postJson($uri)->assertOk();
    $this->travelTo($end);
    expect($access->authorizedGalleryMetadata($this->agencyId, $id))->toBeNull();
    $this->getJson($uri)->assertForbidden();
    $this->postJson($uri)->assertForbidden();
});

test('gallery theme settings persist, validate, and surface in guest share summary', function () {
    $created = $this->postJson('/api/v1/galleries', [
        'title' => 'Themed Wedding Gallery',
        'full_gallery_enabled' => true,
    ])->assertCreated();

    $galleryId = (string) $created->json('data.id');
    expect($created->json('data.theme'))->toBe([
        'font' => 'inter',
        'color_mode' => 'light',
        'photo_size' => 'medium',
        'padding' => 'small',
        'template' => 'original',
    ]);

    $this->patchJson("/api/v1/galleries/{$galleryId}", [
        'theme' => ['font' => 'invalid-font'],
    ])->assertUnprocessable()->assertJsonValidationErrors('theme.font');

    $updatedTheme = [
        'font' => 'playfair',
        'color_mode' => 'dark',
        'photo_size' => 'large',
        'padding' => 'large',
        'template' => 'central_card',
    ];

    $this->patchJson("/api/v1/galleries/{$galleryId}", ['theme' => $updatedTheme])
        ->assertOk()
        ->assertJsonPath('data.theme', $updatedTheme);

    $this->postJson("/api/v1/galleries/{$galleryId}/publish")->assertOk();
    $share = $this->postJson("/api/v1/galleries/{$galleryId}/grants", [
        'allowed_mode' => 'full',
    ])->assertCreated();

    $this->withHeaders(['X-Pixera-Gallery-Token' => (string) $share->json('data.access_credential')])
        ->postJson('/api/v1/guest-shares/'.$share->json('data.share_reference').'/session')
        ->assertOk()
        ->assertJsonPath('data.theme', $updatedTheme);
});
