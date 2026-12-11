# Pixera MVP completion tracker

Updated: 2026-12-11

This tracker distinguishes source inspection, automated checks, mounted-browser checks and live provider checks. No live Google OAuth, Drive transfer, or SightRadar operation is claimed without owner execution and evidence.

## Current gate

**BLOCKED — ready for owner-led live Google Drive testing.** The source and automated coverage are present, but the local PostgreSQL connection and an actual browser OAuth/Drive run remain unverified in this session. SightRadar remains disabled and its live test is separately gated.

## Requirement status

| Area | Status | Evidence / source | Remaining gate |
|---|---|---|---|
| Main `.env` normal development | IMPLEMENTED | Main `.env` uses local PostgreSQL, database queue/cache, Drive enabled, and `127.0.0.1:8000`; environment backups are outside the repository; config readback matches | Verify owner browser runtime |
| Environment preservation | COMPLETE | Six environment files backed up to `C:\Users\brije\.pixera-backups\mvp-completion-20261211`; specialized `.env.demo`, `.env.sandbox`, and `.env.testing.pgsql` retained | None for local file preservation |
| Identity/runtime flags | IMPLEMENTED | `config/identity.php`, identity controllers, registration/session/settings routes; flags enabled in main `.env` | PostgreSQL-backed login/registration and email-link flow |
| Google OAuth security | IMPLEMENTED | OAuth controller/service, PKCE/state/session binding, encrypted token manager, callback route `api/v1/integrations/google-drive/callback` | Owner completes Google sign-in/consent; live callback verification |
| Studio Google Drive settings | COMPLETE | `GoogleDriveSettingsCard.vue`, administration/settings API and mounted settings route | Browser visual acceptance |
| Gallery Drive controls | COMPLETE | `GalleryDetailPage.vue`, `GoogleDriveGalleryController`, gallery Drive routes | Browser workflow with a real gallery |
| Nested Drive folders/pagination | COMPLETE | Drive folder API/service and frontend storage API navigation/pagination/stale-response handling | Live Drive folder response |
| App-owned folder creation/linking | COMPLETE | Gallery Drive controller/service and tenant-scoped tests | Live writable-folder test |
| Multi-page import | COMPLETE | `GoogleDriveGalleryImportService`, inventory jobs, durable intents and duplicate/version handling | Live synthetic folder import |
| Multiple-photo upload | COMPLETE | `DirectUploadService`, upload intent endpoints, `LocalPhotoUpload.vue`, retry/cancel/progress tests | Live browser upload and Drive confirmation |
| Scheduled Drive reconciliation | COMPLETE | `media:reconcile-drive`, fifteen-minute scheduler, `StorageSyncReconciliationService`, queued work | Worker/scheduler runtime and live Drive change |
| Gallery management | COMPLETE | Gallery pages/controllers/services and `GalleryManagementMvpTest.php` | Browser acceptance |
| Secure gallery sharing | COMPLETE | Share-link/session routes, `GuestShareController`, `ShareGalleryModal.vue`, expiry/revocation tests | Browser guest-flow acceptance |
| QR code | COMPLETE | `resources/js/features/galleries/qrCode.js`, frontend QR tests | Decode generated QR in browser; localhost limitation applies |
| Guest gallery | COMPLETE | `GuestGalleryPage.vue`, guest-share APIs, private media delivery and security tests | Browser acceptance with a real share link |
| SightRadar architecture | COMPLETE | Face module adapters, consent/session/queue/storage safeguards and feature tests | No live provider claim |
| SightRadar live operations | BLOCKED | Main `.env`: `FACE_RECOGNITION_ENABLED=false`, webhook and sandbox false; bounded plan remains gated | Separate owner approval for dataset, collection, privacy and spend |
| Privacy/compliance | PENDING OWNER ACTION | Technical consent, cleanup and bounded-sandbox controls exist | Owner/provider/legal confirmation before transmitting photographs |
| PostgreSQL main DB | BLOCKED | Main `.env` points to `storix` on `127.0.0.1:5432`; read-only PDO identity check succeeded as role `postgres`; `pg_dump` is unavailable, so pending migrations were not applied | Install/provide approved PostgreSQL client backup tooling or owner-supplied backup, then review four pending migrations |
| PHPStan level 5 | COMPLETE | `vendor/bin/phpstan analyse --configuration=phpstan.neon.dist --no-progress --memory-limit=1G`: 0 errors | None |
| Full backend/frontend quality gates | IMPLEMENTED | Focused Pest 93/93 (1,093 assertions); frontend Node tests 215/215; Vite build passed; Composer validate/audit passed; Pint passed; git diff check passed; full Pest 801/828 passed with 24 skipped | Resolve or explicitly accept three pre-existing non-MVP failures in CashBook, PaymentLedger, and Tasks private document retrieval |
| Sanitized final source archive | PENDING | Approved scripts: `scripts/export-source.ps1`, `scripts/test-source-export.ps1` | Run after final source changes; PowerShell availability check |

## Verification evidence

- Current branch: `face_recognition`.
- Current HEAD: `e63d3ed development cicd setup`.
- Pre-existing working-tree changes preserved: three finance/workforce migration edits.
- Installed versions observed: PHP 8.5.13 (per project workflow baseline), Laravel 13.46.0, Boost 2.11.1, Pest 5.4.0, Pint 1.32.3, Larastan 3.13.2, PHPStan 2.3.7.
- Route inspection confirms Drive OAuth, gallery Drive, guest share, private media, settings, and face-search routes are registered.
- Scheduler inspection confirms `media:reconcile-drive` runs every fifteen minutes with overlap protection.
- Herd/browser reachability confirms `https://pixera.test/login` renders the real Pixera login page; no credentials or OAuth consent were entered.
- Source security passed for 996 tracked files; export regression passed 420 synthetic checks with file-symlink coverage unavailable under host privilege limits.
- Sanitized archive: `pixera-final-mvp-source.zip`, 993 files, 1,979,063 bytes, SHA-256 `CA6730898FE75CA924EFAD3C034354601C7D114A30452659B635E2B7E94B55B7`.
- Full Pest run: 801 passed, 3 failed, 24 skipped, 4,411 assertions. The failures are existing Cash Book receipt evidence, Payment Ledger private proof/receipt access, and Tasks private photograph document access; each expected `200` and received `404`. No Drive/guest-share/face test failed in the focused run.

## Owner actions

1. Confirm the existing PostgreSQL role/password and database identity for `storix`; do not use a replacement database.
2. Start the normal web server, database queue worker, and scheduler after DB verification.
3. Complete Google OAuth manually in Chrome and run the synthetic Drive workflow.
4. Record actual import, upload, manual-sync, scheduled-sync, share, QR, and guest results here.
5. Separately approve or reject the exact bounded SightRadar live test plan before enabling recognition.

## Commands

Normal runtime:

```text
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work database --queue=default,drive-sync,media-processing,media-cleanup --timeout=170 --tries=3
php artisan schedule:work
```

Useful pages:

- `http://127.0.0.1:8000/`
- `http://127.0.0.1:8000/settings/google-drive`
- `http://127.0.0.1:8000/galleries`

Do not run PostgreSQL guarded tests or any live SightRadar test until their existing approval gates are satisfied.
