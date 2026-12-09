# Pixera — Windows-Native Sandbox Testing & Readiness Guide

This document defines the native Windows development and bounded SightRadar sandbox workflow **without** WSL2, Docker, Ubuntu VMs, local Redis, local AI models, or Laravel Horizon on Windows. Production continues to target Hostinger KVM 4 Ubuntu with PostgreSQL, Redis, Laravel Horizon, Supervisor, Nginx, and SightRadar API.

---

## 1. Local Windows Architecture & Isolated Sandbox `.env` Setup

Keep your normal development `.env` disabled (`FACE_RECOGNITION_ENABLED=false`, `FACE_RECOGNITION_WEBHOOK_ENABLED=false`, `MEDIA_GOOGLE_DRIVE_ENABLED=false`, `FACE_RECOGNITION_SANDBOX_MODE=false`).

When separately authorized to run an isolated sandbox session on Windows against a dedicated PostgreSQL database (never overwriting your standard `.env`), run commands with an isolated `.env.sandbox` (e.g. `APP_ENV=local` and `--env=sandbox` or temporary shell-scoped exports copied from `.env.example`):

```dotenv
APP_ENV=local
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=<DEDICATED_LOCAL_SANDBOX_DB>
DB_USERNAME=<DEDICATED_LOCAL_SANDBOX_USER>
DB_PASSWORD=

QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=180
DB_QUEUE_AFTER_COMMIT=true
CACHE_STORE=database

MEDIA_GOOGLE_DRIVE_ENABLED=false
FACE_RECOGNITION_ENABLED=false
FACE_RECOGNITION_WEBHOOK_ENABLED=false
FACE_RECOGNITION_PROVIDER=sightradar
SIGHTRADAR_BASE_URL=https://api.sightradar.com
SIGHTRADAR_API_KEY=
SIGHTRADAR_TEST_COLLECTION=pixera-test-event-001

FACE_RECOGNITION_SANDBOX_MODE=false
FACE_RECOGNITION_SANDBOX_RUN_ID=
FACE_RECOGNITION_SANDBOX_AUTHORIZED_RUN_ID=
FACE_RECOGNITION_SANDBOX_AGENCY_ID=
FACE_RECOGNITION_SANDBOX_GALLERY_ID=
FACE_RECOGNITION_SANDBOX_MAX_INDEXING=10
FACE_RECOGNITION_SANDBOX_MAX_SEARCHES=5
FACE_RECOGNITION_SANDBOX_MAX_CREDITS=1395
FACE_RECOGNITION_SANDBOX_CHECKSUMS=
```

### Required PostgreSQL Tables

Verify all core Laravel queue/cache tables plus biometric & atomic budget ledger tables exist before starting any worker:
- `jobs`, `job_batches`, `failed_jobs` (`0001_01_01_000002_create_jobs_table.php`)
- `cache`, `cache_locks` (`0001_01_01_000001_create_cache_table.php`)
- `face_collections`, `face_asset_index_states`, `face_search_sessions`, `face_search_matches`, `temporary_selfies`, `biometric_consents`, `biometric_deletions`, `agency_face_quotas`, `face_provider_usage_logs`, `face_webhook_events`, `face_provider_concurrency_leases`
- `face_sandbox_run_budgets` (`2026_12_06_120000_create_face_sandbox_run_budgets_table.php`)

---

## 2. Native Windows Background Worker & Timeout Boundaries

`App\Modules\MediaAndGalleries\Support\QueueRouting` automatically maps all six queues (`default`, `drive-sync`, `media-processing`, `media-cleanup`, `face-index`, `face-webhooks`) onto the active `database` queue connection on Windows and onto `redis-*` connections when `QUEUE_CONNECTION=redis` in Linux staging/production.

Run **at most one conservative single-process worker** on Windows:

```powershell
php artisan queue:work database --queue=default,drive-sync,media-processing,media-cleanup,face-index,face-webhooks --sleep=2 --tries=1
```

### Timeout & Retry-After Invariants

| Job Class | Queue | `$timeout` | `DB_QUEUE_RETRY_AFTER` | Redis/Horizon Supervisor |
| --- | --- | --- | --- | --- |
| `CleanupPrivateMediaJob` | `media-cleanup` | `60s` | `180s` | `supervisor-media-cleanup` (`90s` < `150s`) |
| `ProcessFaceWebhookJob` | `face-webhooks` | `60s` | `180s` | `supervisor-face-webhooks` (`90s` < `150s`) |
| `SyncDriveChangesJob` | `drive-sync` | `90s` | `180s` | `supervisor-drive-sync` (`120s` < `180s`) |
| `SyncLinkedFolderInventoryJob` | `drive-sync` | `90s` | `180s` | `supervisor-drive-sync` (`120s` < `180s`) |
| `GenerateAssetThumbnailsJob` | `media-processing` | `90s` | `180s` | `supervisor-media-processing` (`120s` < `180s`) |
| `ProcessFaceIndexIntentJob` | `face-index` | `90s` | `180s` | `supervisor-face-recognition` (`120s` < `180s`) |
| `ProcessFaceRemovalIntentJob` | `face-index` | `90s` | `180s` | `supervisor-face-recognition` (`120s` < `180s`) |

### Native Windows Limitations (Explicit Caveats)

- **No `ext-pcntl` / `ext-posix` on Windows:** Laravel CLI on Windows cannot install `SIGALRM` hard job timeout preemption or `SIGTERM`/`SIGUSR2` graceful Horizon reloads. A hung PHP step will not be killed mid-blocking-syscall by `--timeout`; HTTP calls therefore rely on explicit Guzzle connect/request timeouts (`SIGHTRADAR_CONNECT_TIMEOUT=5`, `SIGHTRADAR_TIMEOUT=30`), and `DB_QUEUE_RETRY_AFTER=180` remains safely above `90s`.
- **Single-process Windows validation only:** Passing Windows `queue:work database` tests verifies Laravel database queue dispatch, `after_commit` transaction safety, job business logic, and PostgreSQL row locking, **not** Linux Horizon supervisor respawn, Redis `BLPOP`, or `PCNTL` preemption behavior.

### Manual Scheduler & Cleanup Execution on Windows

Because Windows local development does not run Linux cron/Supervisor:

```powershell
php artisan media:cleanup-temp
php artisan schedule:run
```

---

## 3. Durable Atomic Sandbox Spending Protection

`BoundedSandboxGuard` enforces hard sandbox ceilings inside PostgreSQL/SQLite row-locked transactions (`face_sandbox_run_budgets` + `SELECT ... FOR UPDATE` + PostgreSQL `CHECK` constraints) rather than volatile cache:

- Persists across worker restarts, `php artisan cache:clear`, and multi-process contention without TTL auto-expiration.
- Requires both `FACE_RECOGNITION_SANDBOX_RUN_ID` (non-empty, never `default-run`, 8–96 safe characters) and an identical `FACE_RECOGNITION_SANDBOX_AUTHORIZED_RUN_ID`.
- Locks each `run_id` permanently to one dedicated `agency_id`, `gallery_id`, and `external_collection_id`.
- Clamps run totals strictly at **10 indexing attempts**, **5 selfie search attempts**, and **1,395 reserved credits**—every outbound attempt including retries reserves budget prior to HTTP dispatch.
- Enforces `FACE_RECOGNITION_SANDBOX_CHECKSUMS` against both the prepared JPEG digest and the verified pre-reencode local fixture checksum (`sourceContentChecksum`) so real pipeline GD sanitization works without relaxing allowlist enforcement.

---

## 4. First Authorized Live SightRadar Sandbox Test Procedure (Synthetic Fixtures Only)

Do **not** run until explicitly approved by the project owner. Never use real client photographs.

1. Generate purely synthetic JPEG test fixtures (`max 5-10` synthetic gallery images + synthetic query selfie), record their SHA-256 checksums, and keep them inside private storage only (`storage/app/private/...`).
2. Seed/select a dedicated non-production sandbox agency & published gallery with `StorageObjectVersion.private_storage_path` pointing to those synthetic fixtures (requiring zero Google Drive OAuth calls when `MEDIA_GOOGLE_DRIVE_ENABLED=false`).
3. Populate isolated sandbox configuration with `FACE_RECOGNITION_ENABLED=true`, `FACE_RECOGNITION_SANDBOX_MODE=true`, matching `FACE_RECOGNITION_SANDBOX_RUN_ID` / `FACE_RECOGNITION_SANDBOX_AUTHORIZED_RUN_ID`, `SIGHTRADAR_TEST_COLLECTION=pixera-test-event-001`, and exact comma-separated `FACE_RECOGNITION_SANDBOX_CHECKSUMS`.
4. Confirm read-only connectivity (`php artisan face:verify-connectivity --authorize-live-readonly`), verify initial wallet balance (`1,498,695` credits at rest), then dispatch `face_index_prepare` intents and run `php artisan queue:work database --queue=face-index --sleep=2 --tries=1 --stop-when-empty`.
5. Execute bounded synthetic selfie search through `GalleryFaceSearchService`, inspect match deduplication, personalized signed URL authorization, consent withdrawal revocation, and private temp cleanup (`php artisan media:cleanup-temp`).
6. Delete disposable remote collection `pixera-test-event-001` via `FaceCollectionManager::deleteCollectionWithHeadroom`, verify `verified_zero=true`, run wallet read-only check again to reconcile exact credit spend (`<= 1,395` credits), and return flags to `false`.

---

## 5. Remaining Linux-Only Production Verification (CI / Staging)

Before Hostinger KVM 4 Ubuntu production go-live:
- Validate `laravel/horizon ^5.52` against PHP 8.4/8.5 (`ext-pcntl`, `ext-posix`) and Redis in an isolated `ubuntu-24.04` GitHub Actions job or Hostinger staging environment **without** adding Linux-only Composer platform requirements to Windows `composer.json`.
- Verify Redis per-queue Horizon supervisors (`supervisor-drive-sync`, `supervisor-media-processing`, `supervisor-media-cleanup`, and conditionally enabled `supervisor-face-recognition` / `supervisor-face-webhooks`), graceful `SIGTERM` / `horizon:terminate`, and `maxProcesses` limits under Redis load.
