# Pixera release readiness — 2026-12-04

Status: local verification gates passed. Production deployment and activation are not authorized by this report. All work remains uncommitted on `richa`, with the development changes present at entry preserved.

## Security update and static analysis

Laravel Framework was updated from 13.43.0 to **13.44.1**. Composer now requires `^13.44.1`, preventing resolution back to an affected Laravel 13 version. The targeted Composer operation changed only `laravel/framework`; the existing Horizon integration and patched Symfony versions were retained. No dependency scripts, Boost regeneration or production operations ran.

[CVE-2026-142610](https://github.com/advisories/GHSA-c25c-x5r7-2v5m) lists Laravel 13.44.1 as patched. The fresh locked Composer audit after installation returned exit 0, with no security vulnerability advisories found. Advisory status is time-sensitive; repeat the audit against the reviewed release lockfile before deployment.

`phpstan.neon.dist` contains the configuration restored byte-for-byte from commit `51acef6`, matching SHA-256 `AA181AB79D2207A40C98A4D858A4334B54140113933597716AB077E37C5E7BA9`. The original `phpstan.neon` path repeatedly disappeared and then rejected writes; its cause is unestablished. The standard .dist filename persists, and CI now selects it explicitly. Export policy includes this exact filename with the same credential and strict UTF-8 checks. It includes Larastan, uses level 5, and analyzes `app`, `routes`, `config`, `bootstrap/app.php` and `bootstrap/providers.php`. No baseline, ignored errors, reduced level or source exclusions were added.

## Actual verification results

Tests use process-only testing settings, an ephemeral test key, in-memory SQLite, array cache/session/mail and synchronous queues. These process-only queue settings do not change deployed `QUEUE_CONNECTION=redis`. Horizon payload/configuration tests exercise the Redis connector without connecting to production Redis. PostgreSQL tests remain separately guarded; SQLite success does not certify PostgreSQL locking/concurrency.

| Check | Actual result on the updated framework |
| --- | --- |
| Composer locked security audit | Passed; zero advisories, including zero High/Critical |
| Composer strict validation | Passed |
| Backend Pest | Passed; 462 tests / 1,575 assertions after the framework patch; final rerun after type fixes passed 463 tests / 1,576 assertions, including the one concurrently added settings test |
| Native frontend tests | Passed; 90 tests |
| Production Vite build | Passed; 64 modules transformed |
| Synthetic export-security regressions | Passed; 410 checks, including the original 408 and two .dist configuration checks; parent-link coverage passed, file-symlink case unavailable under host privileges |
| PHPStan level 5 | Passed; zero errors using the restored .dist configuration and serial `--debug` execution; original parallel Windows worker run stalled |
| Source-security scan / final diff checks | Passed; 392 current files scanned; whitespace check clean |
| Pint | Passed for explicit analysis-correction files |
| Live Linux SMTP/Redis/Horizon and PostgreSQL acceptance | Not executed; remains an operator release gate |

The static-analysis restoration initially found 51 errors. Corrections document the actual Resource-to-model delegation, precise existing cast return shapes and relationship generic types, declare the abstract request rules contract, and use APIs declared by paginator/model contracts. Membership eligibility now requires explicit ready/active values rather than fallback eligibility. No permissions, schema or analysis rules were relaxed. A one-line model attribute lookup correction was applied to the concurrently created SettingsWrites service; its behavior is unchanged.

Reproduction commands for the existing isolated test shell (never run these against production): `php vendor/bin/pest --configuration=phpunit.xml --compact`, `node --test tests/Frontend/*.test.js`, `npm run build`, `php vendor/bin/phpstan analyse --configuration=phpstan.neon.dist --no-progress --memory-limit=512M --debug -v --error-format=json`, `composer audit --locked --no-interaction`, and `pwsh -NoProfile -File scripts/test-source-export.ps1`. Linux CI retains normal PHPStan execution; the serial debug switch was needed only for this Windows host's stalled parallel workers.

Concurrent settings development appeared during verification, including `2026_12_04_104442_create_standalone_settings_tables.php` and a placeholder settings test. Those additions remain preserved and are not accepted for release merely because this application's current tests/analyzer passed. Their migration and functionality are outside this authentication activation plan. Freeze and independently review the combined candidate before deployment; if further changes land, rerun the gates against that final candidate. `.env` and `vhost.txt` hashes matched their task-entry values; APP_KEY/credentials remained unchanged. No face-recognition/storage implementation or existing migration was changed by this task.

## Production settings to apply only after owner approval

This block is a deployment specification, not an edit to a private ENV file. Preserve the existing APP_KEY, PostgreSQL credentials/target, Redis credentials and database numbers, storage credentials, Vhost and other working module settings. Preserve any separately approved platform settings; this release does not enable or provision platform administrators.

```dotenv
APP_NAME=Pixera
APP_ENV=production
APP_DEBUG=false
APP_URL=https://pixera.in

PIXERA_IDENTITY_RUNTIME_ENABLED=true
PIXERA_IDENTITY_LIFECYCLE_ENABLED=true
PIXERA_ADMINISTRATION_ENABLED=true
PIXERA_EMAIL_LINK_PROOF_APPROVED=true
PIXERA_SMTP_SENDING_ENABLED=true
PIXERA_IDENTITY_DELIVERY_MODE=smtp
PIXERA_ALLOW_UNVERIFIED_LOCAL=false
PIXERA_LOCAL_ONBOARDING_ENABLED=false
PIXERA_EMAIL_VERIFICATION_MINUTES=60
PIXERA_INVITATION_HOURS=48

AUTH_GUARD=web
AUTH_MODEL=App\Models\User
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_DOMAIN=null
SESSION_PATH=/

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.resend.com
MAIL_PORT=465
MAIL_USERNAME=resend
MAIL_FROM_ADDRESS=info@pixera.in
MAIL_FROM_NAME=Pixera
MAIL_URL=
MAIL_REQUIRE_TLS=true
MAIL_EHLO_DOMAIN=pixera.in

QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_QUEUE_CONNECTION=default
HORIZON_REDIS_CONNECTION=default
REDIS_QUEUE=default
REDIS_QUEUE_RETRY_AFTER=90
```

Keep the existing private `MAIL_PASSWORD` (the Resend API key); it is intentionally omitted. If an existing non-default Redis connection or queue is deployed, preserve its reviewed names in the corresponding variables instead of moving live work to `default`. Keep existing deployment-specific Redis/Horizon prefixes unchanged; staging and production must have separate prefixes and Redis databases or instances. Do not change prefixes while pending jobs remain in the old namespace. Do not change SESSION_COOKIE or an established compatible session-encryption setting casually. With the existing PHP dotenv parser, the unquoted AUTH_MODEL value above retains its namespace backslashes.

Set **AUTH_PASSWORD_BROKER** to **users**. This public setting is expressed as prose to respect the repository scanner's strict password-assignment rule. The lifecycle guard also requires the standard users provider and password_reset_tokens database table on the application's configured connection.

The proof-policy flag represents owner approval to treat a delivered email link as email possession; SMTP setup alone does not approve that policy. The mailer requires implicit TLS on port 465, matching [Resend's SMTP settings](https://resend.com/docs/send-with-smtp). No Resend SDK is needed. Verification, recovery and invitation secrets remain encrypted in queued payloads and hashed in their database records. Transport acceptance is not mailbox receipt or completed email verification.

## Migration requirements

No new migration or schema alteration is introduced by the Laravel security update or PHPStan restoration. Before future activation, inspect the actual production migration ledger and a verified restorable backup. Identity requires the base users/password-reset/session tables, jobs/failed-jobs tables, Sanctum migration and these existing migrations in order:

1. `2026_12_03_120000_create_agency_identity_tables.php` — agencies, scoped memberships, roles, permission assignments and audit.
2. `2026_12_03_150000_expand_agency_administration.php` — identity/onboarding status, invitations, tenant-scoped invitation roles, settings and audit support.
3. `2026_12_03_160915_add_identity_lifecycle_support.php` — purpose/authority and transport timestamps, reset metadata, one-use email verification records.

The later `2026_12_03_172334_create_platform_administration_tables.php` is a separate platform milestone. Review its actual ledger state and authorization separately; do not use an unqualified migrate command to apply it incidentally. Existing platform-enabled registration also requires its `platform_controls` row. Preserve existing roles and memberships; no blanket administrator upgrade or seeding is part of this release.

After approval, from the verified release directory on the exact approved database target:

```bash
php artisan migrate:status --no-interaction
php artisan migrate --pretend --path=database/migrations/2026_12_03_120000_create_agency_identity_tables.php --force --no-interaction
php artisan migrate --pretend --path=database/migrations/2026_12_03_150000_expand_agency_administration.php --force --no-interaction
php artisan migrate --pretend --path=database/migrations/2026_12_03_160915_add_identity_lifecycle_support.php --force --no-interaction
```

Preview each pending migration just before applying it, after its prerequisites exist; reviewing all three previews on an empty database cannot resolve later table alterations. If a prerequisite is absent, stop and review the full base schema plan. Only after target, backup, migration diff and lock/maintenance window approval, apply each pending authorized path in the same order by removing `--pretend`. Already applied migrations are skipped; never recreate tables or reset the database. No live migration commands were executed here.

## Linux verification and release procedure

All commands below are for an authorized Linux operator. None were run on Hostinger by this task. First verify in staging with a dedicated PostgreSQL test database, separate Redis namespace/database, controlled recipients, and a private staging APP_KEY; do not copy production secrets into test reports. Record pass/fail and safe correlation IDs only, never proof URLs, tokens or credentials.

### Runtime, artifact and TLS checks

Use the existing application Unix user and the real release directory; its absolute path and service names are infrastructure-specific and are not invented here. Use PHP 8.5 or a separately approved runtime that satisfies the lockfile. Linux must have `pcntl`, `posix`, `redis`, `pdo_pgsql`, OpenSSL and the other Composer-required extensions.

```bash
php -v
php -m
composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts
composer check-platform-reqs --no-dev
composer validate --strict
composer audit --locked --no-interaction
php artisan package:discover --no-interaction
php artisan --version
timeout 20 openssl s_client -connect smtp.resend.com:465 -servername smtp.resend.com -verify_hostname smtp.resend.com -verify_return_error -brief </dev/null
```

Expect Laravel 13.44.1, successful platform checks, a clean audit and a verified TLS certificate. Do not use Windows-only extension exclusions in Linux deployment. The TLS check does not authenticate SMTP or send mail. Install the reviewed build artifact from `npm ci --ignore-scripts && npm run build` in the build environment; do not install development build tools into the live release unnecessarily.

### Redis and Horizon

After checking the configured target privately, test the application's configured queue Redis connection. The following checks only PING and one expiring key owned by this verification; it never clears Redis or consumes pending jobs:

```bash
php artisan tinker --execute '$name = config("queue.connections.redis.connection"); $redis = Illuminate\Support\Facades\Redis::connection($name); $redis->ping(); $key = "pixera-release-check:".Illuminate\Support\Str::uuid(); try { $redis->setex($key, 60, "synthetic"); if ($redis->get($key) !== "synthetic") { throw new RuntimeException("Redis verification failed"); } echo "Redis PING and isolated key check passed\n"; } finally { $redis->del($key); }'
php artisan horizon:status
php artisan schedule:list
```

Run `php artisan horizon` through the existing process manager as the application user with the verified release directory as its working directory. Keep it restarting on exit, send graceful termination, and allow at least 120 seconds to stop. Its configured job timeout (30s) is below the supervisor timeout (60s), which is below Redis retry_after (90s). Do not start competing default-queue workers. After deployment, `php artisan horizon:terminate` asks old workers to finish; verify the process manager starts workers using the new release. Set the existing scheduler to run `php artisan schedule:run` once a minute. Confirm `horizon:snapshot` runs every five minutes when production uses Redis. Do not flush Redis or blindly retry failed jobs. Horizon web dashboard/API access must remain denied in production until a separate operator policy is approved.

### End-to-end acceptance with controlled identities

After staging activation, and separately after owner-approved production activation, use the actual browser UI with controlled mailboxes:

1. Register one synthetic studio account. Confirm no authenticated session or verified timestamp is created. Inspect safe queue/audit status: pending then transport_accepted. Confirm the real message is from info@pixera.in, its links use the expected environment origin, and a mailbox actually receives it. In staging the link origin must be staging, not pixera.in.
2. Confirm login fails before verification. Open the email, explicitly verify, then sign in. Confirm a new session, no automatic tenant selection, and successful access only after selecting the permitted studio. Reject a foreign studio ID, revoked membership and insufficient role.
3. Request verification resend; confirm the old link is invalidated, the new link works once, and expired/changed-email links fail. Unknown-account requests must remain generic and rate-limited.
4. Request forgot-password, receive the real message, reset once and sign in with the new password. The old password, replayed reset and stale sessions must fail; email verification and memberships must remain intact. Record no password or reset link.
5. Invite a new employee, receive activation mail, let the employee choose a password, and confirm explicit studio selection and only the assigned roles. Invite a verified existing account through the acceptance flow. Resend/revoke and wrong-recipient/foreign-agency proof must fail safely without automatic identity linking.
6. Confirm actual Redis consumption by Horizon: the controlled identity job leaves pending state and the database/audit records the outcome. In staging only, simulate an SMTP outage and restore transport; bounded retries must succeed or finish with safe failed status. A restart must not replay already accepted work. Do not intentionally break production SMTP for this test.

Review Resend's email records and receiving-mailbox headers for the controlled messages. Verify SPF/DKIM alignment and the deployed DMARC policy. A verified domain is reported by the owner, not independently certified by this local run. Avoid screenshots/log exports containing live link fragments or recipient data.

### Approved production deployment sequence

Prepare a secure fallback artifact and backup first. Hold new writes and stop/drain the existing workers through the process manager before applying any pending authorized schema change. Preserve encrypted pending-job compatibility and APP_KEY. Apply only reviewed environment settings and pending authorized migrations, then publish the immutable release using the existing deployment system without changing Vhost configuration.

From that release directory, after the separately approved environment/migration steps:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan horizon:terminate
php artisan horizon:status
```

Resume the process manager and application traffic using the existing operational procedure; if workers were stopped, start them before expecting an active Horizon status. Rebuild routes as well as configuration because identity endpoints are conditionally registered. Verify the PHP-FPM/opcache process uses the new artifact through the existing service procedure. Repeat the controlled acceptance checks, then record the final release decision. Keep `QUEUE_CONNECTION=redis` throughout. Do not run composer setup, key generation, migration reset, queue clearing, role-upgrade seeders or Boost installation/regeneration.

## Rollback and containment

There is no new schema to reverse for this patch. Do not use `migrate:rollback`, `migrate:fresh`, reset, table drops or destructive seeders. Existing administration and lifecycle migrations explicitly reject automatic rollback. Preserve all users, memberships, verification/reset records, invitations, audit history, storage and Redis jobs.

If authentication must be contained after activation, obtain incident approval, stop new identity writes and drain/stop workers through the existing process manager. Privately set identity runtime/lifecycle/SMTP sending flags to false and delivery mode to simulated, keep both local bypass flags false, and keep `QUEUE_CONNECTION=redis`. Rebuild config/routes and restart workers only after verifying their intended disabled behavior. Route flags alone do not terminate unrelated existing platform sessions; preserve platform policy and handle session revocation under the incident procedure. Already sent messages cannot be recalled.

Exact containment settings for an approved incident action:

```dotenv
PIXERA_IDENTITY_RUNTIME_ENABLED=false
PIXERA_IDENTITY_LIFECYCLE_ENABLED=false
PIXERA_EMAIL_LINK_PROOF_APPROVED=false
PIXERA_SMTP_SENDING_ENABLED=false
PIXERA_IDENTITY_DELIVERY_MODE=simulated
PIXERA_ALLOW_UNVERIFIED_LOCAL=false
PIXERA_LOCAL_ONBOARDING_ENABLED=false
QUEUE_CONNECTION=redis
```

From the selected compatible secure artifact, rebuild `php artisan config:cache`, `php artisan route:cache` and `php artisan view:cache`. Gracefully restart Horizon using the existing process-manager procedure and `php artisan horizon:terminate` if its old master is still running. Do not replay or discard queued identity jobs automatically while lifecycle is disabled; quarantine/review them under the incident plan before reactivation. Preserve the previous private environment snapshot securely for selective feature-setting recovery, never replace the current secrets/APP_KEY or queue connection blindly.

Roll back application code only to a reviewed artifact that also contains Laravel **13.44.1 or later** and understands the deployed schema and pending encrypted jobs. Do not roll back to vulnerable 13.43.0. If no compatible secure fallback exists, keep identity functionality disabled and forward-fix. Restore the previous approved feature settings when safe, while retaining the secure framework, Redis queue and existing secrets/APP_KEY; rebuild caches, restart workers gracefully and repeat acceptance checks. Previously issued proofs remain governed by expiry, current token hashes and delivery state; revoke/reissue deliberately if incident policy requires it, never by changing APP_KEY.

A database restore is a separate disaster-recovery action requiring approval and a reviewed point-in-time/data-loss plan. It is not a routine rollback for this source update.

## Remaining release gates

The owner must approve the concrete artifact, email-possession policy flag, exact migration plan if anything is pending, maintenance/restart window and production activation. Local tests do not replace Linux live SMTP/Redis/Horizon acceptance, database backup/restore evidence, PostgreSQL concurrency testing or independent review. No push, merge, deployment or production activation was performed.
