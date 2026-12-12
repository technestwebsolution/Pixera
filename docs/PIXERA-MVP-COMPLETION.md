# Pixera MVP completion tracker

Updated 2026-12-11, Asia/Kolkata. Baseline branch `face_recognition`, commit `fad5bf4a4a4a9e20299bd5acde84743ac4760c14`. The initial worktree was clean. This correction is in the working tree. The four users and four studios remained present after runtime verification.

## Acceptance status

The local application is running at `http://127.0.0.1:8000` for owner-led Drive testing. Use a synthetic test studio, gallery and folder. Google OAuth, Drive transfers and SightRadar have no live acceptance evidence from this phase.

| Area | Source and automated evidence | Local PostgreSQL or Chrome evidence | Pending |
|---|---|---|---|
| Main environment and identity | Existing main environment retained. Identity suite covers registration, login, lifecycle, studio ownership and permissions. | PostgreSQL 18.6 at `127.0.0.1:5432/storix`, role `postgres`. Chrome loaded actual login and registration pages. | Owner signs into the intended studio and confirms its permissions. |
| Migrations and recovery | All 32 previously committed migrations were already applied. No migration command modified the database. | Saved a 317,966-byte custom-format backup outside the repository with owner/SYSTEM access. `pg_restore --list` and a full archive read to NUL passed. Source counts at backup were four users and four studios. | Restoration into a recovery database was outside this correction. |
| Loopback OAuth | Configured callback and allowed origin match the active loopback URL. Sanctum and host-scoped, HttpOnly, SameSite=Lax sessions verified from configuration. Existing OAuth tests exercise state, PKCE, session binding, revocation and replay. | Chrome used the compiled build on loopback. The previous Vite hot marker was moved into the local Pixera diagnostic directory because it pointed at the Herd origin. | Owner completes Google sign-in, 2FA and consent. |
| Studio Google Drive settings | Dedicated Settings tab mounts account-level connection, reconnect, disconnect confirmation and synchronization status. | Mounted Chrome fixture exercised the tab with mocked identity and Drive responses. | Confirm the real connected account and callback return destination. |
| Folder selection and creation | Modal supports My Drive, nested folders, breadcrumbs, paging, empty states, Link Folder and Link & Import. Provider writability gates uploads. Creation correlates an app marker and a Drive-generated ID across uncertain retries. | Mounted Chrome fixture opened a nested empty folder and linked it for import. | Confirm picker visibility and real provider permissions with the existing scopes. |
| Multi-page import | Each request processes a bounded page. Durable folder checkpoints hold continuation server-side. Tests cover 251 photos, interruption and recovery, duplicate detection, updated assets, hidden publication, and relink/revocation fencing. | Mounted Chrome fixture called both pages and updated the grid and count. | Verify repeated live import and provider paging. |
| Refresh, sync and thumbnails | Drive changes emit gallery refresh. Background polling refreshes on changes. Photo pagination, unsaved settings and active previews retain their state. Versioned private thumbnails load up to four at a time, with failure/retry. The lightbox owns and aborts its requests. | Mounted Chrome fixture exercised refreshed photo tiles and rapid preview navigation. Chrome also exercised sync polling while an unsaved title remained intact. The scheduler executed local Drive reconciliation with zero linked folders. | Owner checks manual/scheduled sync and new thumbnails after direct Drive additions. |
| Photo uploads | Browser queue captures agency, tenant generation, gallery, folder, connection generation and a stable intent key. At most two work concurrently. Files are validated before hashing. Cancellation aborts local work, and retry uses the same remote correlation. Gallery archive and writable destination checks run on the server. | Mounted Chrome fixture exercised drop, transfer, thumbnail verification and grid refresh. | Owner confirms Drive originals, ambiguous outcomes and updated queue statuses against Google. |
| Share links and QR | Current issuance response contains the share URL and grant without legacy reference fields. Expiry, revocation, rotation, tenant isolation and download permissions have backend coverage. New links stay available in the mounted dialog memory. | Chrome downloaded the synthetic PNG. An offline pixel decoder recovered the exact synthetic URL and fragment. Chrome redeemed a synthetic fragment against a mocked guest endpoint. | Real app-issued QR, guest redemption and private media delivery with the owner test gallery. |
| Guest gallery | Full Gallery remains independent of biometric consent. Selfie upload, a mobile camera affordance and readiness text use guest context. Existing recipient and search-session restrictions remain in place. | Mounted Chrome fixture showed the recognition-disabled Full Gallery experience. | Owner tests the synthetic gallery link and downloads. |
| Face recognition | Existing fake provider suites exercise image preparation, indexing, collection ownership, search, consent withdrawal, private personalized media and stale version handling. Manual imports reuse durable work intents. Imports prepared while the runtime is off require a gallery indexing request. | Main recognition and sandbox are off. The ordinary worker excludes face queues. | A single live Drive-to-SightRadar run requires checksums, provider terms, scope and spend approval. |
| Cash Book, Payment Ledger and Tasks | Reproduced all three 404s. Canonical Windows paths were compared to a POSIX separator. Private downloads now use the native separator, and the existing authorization and integrity checks pass. | Exercised with the native Windows test runner. | Protected Chrome tests with the owner's studio are still pending. |
| Layout and navigation | Existing design system retained. The three unfinished navigation items are labeled Coming Soon. | Actual login checked at 1440×900, 768×1024 and 390×844. Actual registration checked at 390×844. The mocked gallery checked desktop and mobile. | Authenticated visual acceptance for dashboard, sidebar, Leads, Clients, Quotations, Events, Payments, Cash Book, Tasks, Workforce, galleries, Settings and platform administration. |

## Quality gates

- Full Pest passed with 807 passing, 24 skipped and 4,468 assertions. Frontend Node passed all 220 tests. Focused Drive, gallery and face suites passed all 96 tests with 1,142 assertions. PHPStan Level 5 reported zero errors. Pint, Vite production build and Git whitespace checks passed.
- The guarded legacy PostgreSQL suite stopped at its safety preflight. The approval value at rest is `PGSQL_TEST_APPROVED=no`.
- The separate disposable tenant runner uses absolute Homebrew paths and POSIX permission handling. Tenant PostgreSQL tests remain blocked on native Windows. The main PostgreSQL checks were runtime inspection and read-only verification.
- Composer validation and audit passed. Source export regression passed 420 checks. The host could not create a file symlink for that one optional case. Parent-link coverage ran.
- The existing source export script verifies allowed archive members, full reads, per-file content hashes and secret scanning. The final ZIP's SHA-256 and size are provided with the artifact.

## Local runtime and owner testing

Native Windows PHP is in use. The existing PHP 8.4.28 web listener was reused. The worker, scheduler and command-line verification use PHP 8.5.13. Installed Laravel is 13.46.0. Worker and scheduler use the same verified `storix` target and database queue. The runtime keeps Drive push, Drive webhooks and live recognition disabled.

Run the following from the repository root only if the respective process has stopped. Use the native PHP 8.5 binary or the matching Herd PHP launcher.

```powershell
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work database --queue=drive-sync,media-processing,media-cleanup,default --no-interaction
php artisan schedule:work --no-interaction
```

1. Open [Pixera login](http://127.0.0.1:8000/login). Select the intended test studio and open [Settings → Google Drive](http://127.0.0.1:8000/settings/google-drive).
2. Complete Google consent in Chrome with the allowlisted account. Confirm Pixera returns to the originating view and identifies the account.
3. Create a synthetic gallery. Pick or create a writable folder, browse into a nested folder and import five synthetic photos. Drop three additional photos. Check originals in Drive, eight distinct Pixera assets, private thumbnails and duplicate-free repeated import.
4. Add one photo directly in Drive and use Sync Now. Add another and let reconciliation run. Check the resulting counts, version/rename handling and last sync time.
5. Publish the gallery, create a Full Gallery link, download its QR and redeem it in a separate Chrome context. Check guest downloads, expiry/revocation, recognition-off text and the desktop and mobile layouts. Loopback QR links resolve only on the computer hosting Pixera. A Herd `.test` URL needs separate DNS, certificate and callback setup on any other device.

### Production PostgreSQL role change

Keep a dedicated migration role to own the schema and perform DDL. Provision an application login without superuser, role or database creation, replication or RLS bypass. Grant database CONNECT, schema USAGE, relevant table operations and required sequence access. Apply default privileges as the deployment owner for future migrations. Separate provisioning and backup identities. Rehearse grants, denial of DDL and access to another database, web and queue writes, backup and rollback in an isolated environment. Switch secrets and restart web and workers only after owner review and successful staging verification. The working local role is unchanged.

## Separate SightRadar test for owner approval

Use a new disposable collection in an isolated sandbox run and an exact account, agency and gallery allowlist. Prepare seven synthetic gallery fixtures and three synthetic queries. Bind the SHA-256 of every original and prepared image in the run manifest and verify before enabling the sandbox. Fixture files and checksums still need approval and binding for the actual run.

| Gallery photo | Expected match for synthetic identity A |
|---|---|
| 1 and 2 | Two separate clear single-face views of A |
| 3 | Group photo containing A and B |
| 4 | Challenging, recognizable view of A |
| 5 and 6 | Single-face images of B and C, neither matches A |
| 7 | No-face image |

Use a positive A selfie, a negative synthetic D selfie and a challenging A selfie. Verify expected matches, record misses and false positives, and verify original download authorization, consent withdrawal and temporary selfie deletion.

1. Verify current SightRadar pricing, processing and retention terms, Google Drive Limited Use and third-party transfer consent before passing any Drive-sourced images to SightRadar. Written provider and owner approval are pending. [Google API Services User Data Policy](https://developers.google.com/terms/api-services-user-data-policy) · [Drive API Terms of Service](https://developers.google.com/workspace/drive/api/terms)
2. Use the existing bounded sandbox workflow with a unique authorized run ID, collection and private checksum allowlist. Propose seven indexing attempts, three search attempts and a reviewed monetary ceiling. Apply the tighter of the authorized credit budget and the guard's existing hard ceiling of 1,395 credits. Stop before any additional attempt would exceed the approved limits. [Windows sandbox procedure](testing/windows-native-sandbox-readiness.md#4-first-authorized-live-sightradar-sandbox-test-procedure-synthetic-fixtures-only)
3. Record fresh and cached timings separately for Drive read, image preparation, provider index/search, database matching, first results page, first authorized thumbnail and first visible photo. Record correctness alongside latency. The previous fresh first-search readings of about 3.99–16.26 seconds do not establish the two-second P95 target. Avoid extrapolating P95 from three synthetic selfies.
4. Reconcile usage and uncertain provider results. Verify disposal of the unique collection, temporary files and synthetic links. Restore the sandbox flags and confirm normal local recognition is still off. Record live evidence only after owner approval and execution.

## Files changed

```
app/Modules/Finance/Services/ExpenseDocuments.php
app/Modules/Finance/Services/PaymentDocuments.php
app/Modules/MediaAndGalleries/DTOs/StorageItemDescriptor.php
app/Modules/MediaAndGalleries/Http/Controllers/GalleryManagementController.php
app/Modules/MediaAndGalleries/Http/Controllers/GoogleDriveGalleryController.php
app/Modules/MediaAndGalleries/Http/Controllers/GoogleDriveOAuthController.php
app/Modules/MediaAndGalleries/Http/Controllers/GoogleDriveSyncController.php
app/Modules/MediaAndGalleries/Services/DirectUploadService.php
app/Modules/MediaAndGalleries/Services/FaceIndexingIntentPreparer.php
app/Modules/MediaAndGalleries/Services/GoogleDrive/GoogleDriveSyncService.php
app/Modules/MediaAndGalleries/Services/GoogleDrive/StorageSyncReconciliationService.php
app/Modules/MediaAndGalleries/Services/GoogleDriveGalleryImportService.php
app/Modules/MediaAndGalleries/Services/Providers/GoogleDriveAdapter.php
app/Modules/Workforce/Services/TaskDocuments.php
docs/PIXERA-MVP-COMPLETION.md
resources/css/app.css
resources/js/App.vue
resources/js/features/administration/components/GoogleDriveSettingsCard.vue
resources/js/features/galleries/components/DriveFolderPicker.vue
resources/js/features/galleries/components/ShareGalleryModal.vue
resources/js/features/galleries/driveImport.js
resources/js/features/galleries/pages/GalleryDetailPage.vue
resources/js/features/galleries/useDriveUploads.js
resources/js/features/galleries/utils.js
resources/js/features/guestGallery/pages/GuestGalleryPage.vue
resources/js/features/settings/SettingsLayout.vue
resources/js/services/galleryApi.js
resources/js/services/storageApi.js
tests/Feature/Modules/MediaAndGalleries/GoogleDriveAdapterTest.php
tests/Feature/Modules/MediaAndGalleries/GoogleDriveOAuthAndWorkflowTest.php
tests/Feature/Modules/MediaAndGalleries/GuestShareSecurityTest.php
tests/Frontend/driveGalleryOperations.test.js
```
