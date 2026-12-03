# Pixera identity runtime activation and acceptance

## Current milestone and authority

The owner-approved [registration amendment](foundation-approval.md#consolidated-registrationlogin-milestone--owner-amendment-2026-12-03) assigns all fourteen Phase 1 tasks to Richa and subsequent independent review to Antigravity. This milestone implements the registration/login/explicit-selection/dashboard/logout slice, not all fourteen work items. Original URS and accepted ADRs remain unchanged. This document contains no passwords, private profile contents or credentials.

## Implemented source

The canonical MembershipAccess contract now has a real Eloquent implementation. Agencies, memberships and customizable roles use UUIDs; existing global users retain integer keys. Seven new tables and composite tenant-aware foreign keys prevent foreign-agency role links. The initial administrator is a role row, not a fixed role enum, and receives the application catalog's currently implemented dashboard.view capability. Identity-only login confers no agency authority. Every dashboard request rechecks membership, agency eligibility and current scoped role permission. Query failure removes selected context; no repository returns an empty list to hide a failure.

Registration creates user/agency/member/role/permission assignments/audit evidence in one transaction and returns to login. Native hashing is used. Registration requires at least 12 password characters and no more than 72 bytes for bcrypt compatibility; sign-in has no registration complexity rule and preserves password contents. Email is not silently lowercased or linked to an existing identity. No real verification email is sent and email_verified_at remains null for new registrations.

Member and role deactivation/removal/edit endpoints are not exposed. Transactional last-active-Admin protection is mandatory before those future mutation capabilities are enabled. Broader permission CRUD, employee invitations, platform administration, full audit/retention/recovery and simulated delivery remain separate work.

## Current operational state — 2026-12-03

The owner separately approved the exact development migration and then local activation only. The migration completed with exit 0 on storix/public at 127.0.0.1:5432; seven new tables, its ledger entry, 23 PostgreSQL constraints and all three composite tenant foreign keys are installed. Migration SHA256: 445DEF0FF06B16BC9FEFA1C855153EB32B85CE6AF01906C5ED5AFE9D1EE68C73. No accounts were created; all seven new tables were verified empty immediately afterward.

Only the two approved local flags in ignored .env are now true, with all other contents and the file ACL preserved. Seven versioned APIs are registered. Database credentials/APP_KEY/TLS/services and the private PostgreSQL testing profile are unchanged. This does not approve guarded PostgreSQL tests or production use. The remainder of this guide describes the gate and exact acceptance steps; earlier pre-approval statements in the source record are historical.

Herd PHP 8.4.28 and its PDO pgsql driver are verified; CLI tests use PHP 8.5.13. Browser automation failed to start its helper with an invalid-directory error. Real browser registration/login/logout and visual acceptance remain unverified. Open /register to perform the manual workflow after reviewing the local privileged/non-TLS connection limitation.

## Runtime gate

PIXERA_IDENTITY_RUNTIME_ENABLED defaults false. Public /, /login and /register render stateless Vue shells, carry a trusted readiness flag and make no identity API request while disabled. No incomplete identity API or dashboard runtime route is registered. The Vue forms display an activation-pending message rather than fake success.

Only after operational approval, migration, appropriate private credentials and verification may the owner privately set:

~~~dotenv
PIXERA_IDENTITY_RUNTIME_ENABLED=true
PIXERA_ALLOW_UNVERIFIED_LOCAL=true
~~~

The second flag takes effect only with APP_ENV=local. It does not verify email ownership and is ineffective in testing/staging/production. Do not use it as a production verification mechanism. Keep running-application DB_CONNECTION=pgsql; SQLite is reserved for isolated tests. The private environment was subsequently changed only for the two explicitly approved activation flags; credentials and other values remain unchanged.

All enabled versioned identity routes use Laravel's web cookie/session/CSRF stack and auth:sanctum where authentication is required, with Sanctum's AuthenticateSession middleware. CSRF bootstrap is the installed /sanctum/csrf-cookie endpoint. No browser bearer token or browser credential storage is introduced. Cookie/security configuration must be appropriate to the actual local HTTP or deployed HTTPS origin.

## API contracts

| Method | Path | Access / result |
| --- | --- | --- |
| POST | /api/v1/auth/register | Public, CSRF, throttled; full_name, agency_name, email, optional phone, password, password_confirmation; 201 message only; no login/context |
| POST | /api/v1/auth/session | Public, CSRF, throttled; email/password; 200 data.user with id/name/email/email_verified_at and data.context=null |
| DELETE | /api/v1/auth/session | Authenticated, CSRF; native logout, session invalidation and CSRF regeneration |
| GET | /api/v1/me | Authenticated identity fields plus current revalidated context agency_id or null; no agency data inferred from global identity |
| GET | /api/v1/agencies | Authenticated; only own active agency memberships, with id/name/membership presentation |
| PUT | /api/v1/auth/agency-context | Authenticated, CSRF; explicit agency_id UUID; no automatic single-agency selection |
| GET | /api/v1/dashboard | Authenticated, freshly revalidated context and dashboard.view permission; own user, current agency and allowed role names; no fabricated metrics |

The unversioned starter /api/user route is superseded by /api/v1/me; no duplicate identity transport is kept. Registration phone is an optional agency contact field, never account-linking evidence.

Mutation inputs reject unsupported privilege/tenant fields. Validation errors use 422 with field errors; invalid/unknown login credentials share the same generic 401 response. Missing context/permission uses 403, expired CSRF 419, throttling 429 and internal failures generic 503. Raw SQL, stack traces and internal failure enums are excluded from API error responses. Registration defaults to three attempts/minute/IP; login is limited by IP plus a hashed account/IP key. These are implementation safety defaults, not approved performance/SLA targets. Existing proposed architecture inventory is historical; these seven routes are the explicitly owner-authorized milestone additions/refinements, not evidence that other proposed APIs exist.

## Observed PostgreSQL readiness

Read-only inspection: PostgreSQL 17.4 development server, 127.0.0.1:5432, database storix, users table present. The configured application connection has superuser/CREATEDB/CREATEROLE/replication/BYPASSRLS privileges and its current connection is not TLS-encrypted. This is not a production-ready runtime credential arrangement. A privileged schema-migration identity and a restricted application identity should be distinguished; do not silently reuse these privileges as the deployed runtime role. No role, service, TLS or credential changes were made. Only the subsequently owner-approved seven-table migration changed the development schema.

The isolated postgresql-storix-testing-5433 service is stopped. Test instance TLS/identity/role/ownership and cross-database denial remain unverified. The private profile remains PGSQL_TEST_APPROVED=no. Do not start a service, reset a password, change grants or set approval=yes without the applicable authorization and established checks. Never paste credentials into chat.

## Reviewed development migration — executed after explicit owner approval

Target: development PostgreSQL 127.0.0.1:5432 / storix. Purpose: create agencies, agency_memberships, agency_roles, permissions, agency_role_permissions, agency_membership_roles and identity_audit_events, plus tenant-aware keys/indexes. Existing users are referenced but not altered or seeded; no accounts are created by the migration. down() drops the new tables and must not be used on populated/shared data without separate destructive-operation approval.

Before approval/execution, confirm there is no bootstrap/cache/config.php or inherited APP_CONFIG_CACHE redirect, verify the effective PostgreSQL host/port/database/schema in the same owner-controlled process and review migration status. Resolve the restricted runtime credential/TLS arrangement privately. The following exact command was approved and executed successfully (exit 0); do not apply additional migrations without reviewing their scope:

~~~powershell
php artisan migrate --database=pgsql --path=database/migrations/2026_12_03_120000_create_agency_identity_tables.php --no-interaction
~~~

Do not substitute migrate:fresh, db:wipe, rollback, truncate or database drops. Migration approval is separate from permission to generate or run additional schema changes. Do not run a general migrate if unrelated pending migrations have not been reviewed.

## Isolated PostgreSQL verification — owner actions first

1. Authorize starting only postgresql-storix-testing-5433 if needed. An elevated owner terminal may then run Start-Service -Name 'postgresql-storix-testing-5433'. Do not modify the development service.
2. Supply the testing role's password only in an owner-controlled interactive PostgreSQL client or the ignored private profile. No password in CLI arguments, shared logs or chat; do not reset it automatically.
3. Read-only interactive connection after service authorization:

~~~powershell
& 'C:\Program Files\PostgreSQL\17\bin\psql.exe' 'host=127.0.0.1 port=5433 dbname=storix_testing user=storix_test_user sslmode=require' -X -W
~~~

4. Follow [the testing strategy](../testing/testing-strategy.md): verify target identity/data directory, TLS, restricted attributes, ownership, zero memberships, rejected other-database connections and the existing guard. Keep approval=no on failure or missing evidence.
5. Obtain separate authorization to apply the reviewed migration to the verified testing target. Only after all established approvals pass may the private profile's approval flag be changed through the approved process and the guarded non-refreshing smoke test executed.
6. The new PostgreSQL identity tests perform no automatic migrations. They require the migrated dedicated test schema plus explicit process-only PIXERA_PGSQL_WRITE_TESTS_APPROVED=yes. They write synthetic fixtures inside transactions and roll them back; concurrency and PostgreSQL compatibility are not established by SQLite results. Do not put the extra process approval flag into the strict private profile.

## Verification and manual browser acceptance

Local source verification: isolated SQLite suite, focused workflow/consumer tests, native Node frontend tests, Pint check-only, Composer metadata/platform/advisories, build and whitespace. PostgreSQL tests, concurrent database races, actual registration persistence and browser acceptance remain pending operational approval. Configured PHPStan remains deferred without recovery. Antigravity review remains pending; Codex checks are not an independent Antigravity attestation.

After private configuration/migration/activation approval:

1. Open http://pixera.test/register; create a synthetic studio account. Do not share its password. Confirm the response returns to login and the email remains unverified.
2. Sign in at http://pixera.test/login. Require the /agencies page even for a single studio.
3. Select the studio explicitly. /dashboard must display the real current user/studio and allowed roles, with unavailable business modules disabled and honest empty states.
4. Refresh and verify server-backed identity/context restoration. Switch studio only through an explicit new selection.
5. Sign out; verify the session is invalidated and /dashboard no longer returns protected content. Verify mobile, keyboard, password toggles, loading/errors, browser console and asset requests.
6. If sign-out cannot be confirmed due to a network failure, the UI removes protected data and offers a retry; it does not claim server logout succeeded.

No browser verification may be marked passed until actually performed against the approved PostgreSQL environment.

## Latest executed local quality gates — 2026-12-03

| Command / check | Actual result | Exit |
| --- | --- | --- |
| php vendor/bin/pest --configuration=phpunit.xml --compact | 298 tests, 644 assertions passed; default PostgreSQL exclusion preserved | 0 |
| node --test tests/Frontend/*.test.js | 34 tests passed | 0 |
| npm run build | Production Vue/Vite bundle compiled | 0 |
| php vendor/bin/pint --test | Passed | 0 |
| composer validate --strict | Passed | 0 |
| composer check-platform-reqs | Passed on CLI PHP 8.5.13 | 0 |
| composer audit --locked --no-interaction | Zero known advisories | 0 |
| PHP syntax validation | Implemented PHP files passed | 0 |
| git diff --check | Passed | 0 |

Only task-owned PHP files were formatted; no project-wide formatter write was run. Frontend tests use Node's built-in runner and installed Vue; no dependency was added or updated. Tests explicitly cover native session-ID rotation, logout/CSRF, generic invalid/unknown login failures, rate limits, atomic registration rollback, no implicit agency selection, actual server dashboard guards, foreign/inactive roles, revocation, query failure and stale frontend completions after logout. Database constraint tests executed here use SQLite; actual PostgreSQL constraints/concurrency remain pending.

Read-only migration preflight verified schema public in storix at 127.0.0.1:5432, existing migration repository and no collisions with any of the seven proposed table names. Local private-profile metadata checks confirm its approved loopback/5433/testing database/role/TLS-require fields and approval=no, without displaying values or connecting to the stopped instance. Laravel CLI configuration checks confirm the Pixera origin, compatible session cookie domain, HttpOnly cookie policy, Lax/Strict SameSite and both runtime/local-email flags remaining disabled at the pre-approval checkpoint; the two flags were subsequently enabled only after the separate owner approval. A successful file-based herd php probe verifies PHP 8.4.28 with PDO pgsql, matching the HTTP header. Actual account/session behavior through Herd remains part of live acceptance; a CLI driver check is not a PostgreSQL browser-workflow attestation.


## Post-activation testing isolation evidence

A deliberate inherited-activation probe caught a real environment-precedence issue: PHPUnit env force values did not replace corresponding inherited $_SERVER values. The pre-correction probe had 295 tests, 292 passed, three route/readiness failures and exit 1. Its database connection remained explicitly in-memory SQLite and no PostgreSQL writes occurred.

Both profiles now explicitly override activation flags in server and env variables. The default SQLite profile additionally pins APP_ENV, DB_CONNECTION, DB_DATABASE, DB_URL, cache/session/queue in both namespaces. UsesIsolatedIdentityDatabase checks testing environment, absence of cached configuration, SQLite driver, :memory: and no database URL before RefreshDatabase can migrate/reset anything. Three regression cases reject PostgreSQL, a filesystem database and a database URL before a connection is made. RefreshDatabase remains opt-in to the new workflow test file, never global. Existing PostgreSQL guard code is unchanged.

The same hostile inherited-activation scenario now passes the full 298-test / 644-assertion suite, exit 0. Pint and syntax checks pass. The new guard does not disable any analyzer, CI check or security test. Frontend checks remain 34 passed with successful production build; dependency inputs are unchanged. Standard commands and current operational approvals above remain applicable.

Read-only post-activation storage checks also confirm the existing users table, configured database session/cache tables and their use of the approved default PostgreSQL connection. Public /, /login and /register return HTTP 200 with the activated runtime capability flag. Documentation checks cover 160 local links/anchors with zero failures; production bundles exclude development fixtures. These checks do not create an identity or substitute for the pending end-to-end browser acceptance.

## Task-specific file inventory

Source/documentation: 23 modified files and 41 created files. The ignored private .env has only the separately approved two-flag change and is intentionally not linked or exported.

### Modified existing files

- [.env.example](../../.env.example)
- [.env.testing.pgsql.example](../../.env.testing.pgsql.example)
- [MemberSessionDecision.php](../../app/Modules/IdentityAndOrganizations/DTOs/MemberSessionDecision.php)
- [MemberAuthenticationFailure.php](../../app/Modules/IdentityAndOrganizations/Enums/MemberAuthenticationFailure.php)
- [app.php](../../bootstrap/app.php)
- [providers.php](../../bootstrap/providers.php)
- [collaboration-workflow.md](../../docs/development/collaboration-workflow.md)
- [foundation-approval.md](../../docs/development/foundation-approval.md)
- [phase-1-implementation-plan.md](../../docs/development/phase-1-implementation-plan.md)
- [phase-1-readiness-checklist.md](../../docs/development/phase-1-readiness-checklist.md)
- [decision-register.md](../../docs/requirements/decision-register.md)
- [phpunit.pgsql.xml](../../phpunit.pgsql.xml)
- [phpunit.xml](../../phpunit.xml)
- [app.css](../../resources/css/app.css)
- [App.vue](../../resources/js/App.vue)
- [AgencySelector.vue](../../resources/js/components/auth/AgencySelector.vue)
- [LoginPage.vue](../../resources/js/features/auth/pages/LoginPage.vue)
- [DashboardPage.vue](../../resources/js/features/dashboard/pages/DashboardPage.vue)
- [DashboardLayout.vue](../../resources/js/layouts/DashboardLayout.vue)
- [app.blade.php](../../resources/views/app.blade.php)
- [api.php](../../routes/api.php)
- [web.php](../../routes/web.php)
- [ExampleTest.php](../../tests/Feature/ExampleTest.php)

### Created files

- [RegisterAgency.php](../../app/Modules/IdentityAndOrganizations/Actions/RegisterAgency.php)
- [ResolveTrustedMemberContext.php](../../app/Modules/IdentityAndOrganizations/Actions/ResolveTrustedMemberContext.php)
- [AgencyWorkspace.php](../../app/Modules/IdentityAndOrganizations/Contracts/AgencyWorkspace.php)
- [MembershipAccess.php](../../app/Modules/IdentityAndOrganizations/Contracts/MembershipAccess.php)
- [AgencyContextController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/AgencyContextController.php)
- [DashboardController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/DashboardController.php)
- [IdentityController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/IdentityController.php)
- [RegistrationController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/RegistrationController.php)
- [SessionController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/SessionController.php)
- [RequireAgencyContext.php](../../app/Modules/IdentityAndOrganizations/Http/Middleware/RequireAgencyContext.php)
- [RegisterAgencyRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/RegisterAgencyRequest.php)
- [SelectAgencyRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/SelectAgencyRequest.php)
- [SignInRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/SignInRequest.php)
- [IdentityResource.php](../../app/Modules/IdentityAndOrganizations/Http/Resources/IdentityResource.php)
- [Agency.php](../../app/Modules/IdentityAndOrganizations/Models/Agency.php)
- [AgencyMembership.php](../../app/Modules/IdentityAndOrganizations/Models/AgencyMembership.php)
- [AgencyRole.php](../../app/Modules/IdentityAndOrganizations/Models/AgencyRole.php)
- [IdentityAuditEvent.php](../../app/Modules/IdentityAndOrganizations/Models/IdentityAuditEvent.php)
- [Permission.php](../../app/Modules/IdentityAndOrganizations/Models/Permission.php)
- [AgencyAccessPolicy.php](../../app/Modules/IdentityAndOrganizations/Policies/AgencyAccessPolicy.php)
- [IdentityServiceProvider.php](../../app/Modules/IdentityAndOrganizations/Providers/IdentityServiceProvider.php)
- [EloquentAgencyWorkspace.php](../../app/Modules/IdentityAndOrganizations/Repositories/EloquentAgencyWorkspace.php)
- [EloquentMembershipAccess.php](../../app/Modules/IdentityAndOrganizations/Repositories/EloquentMembershipAccess.php)
- [api.php](../../app/Modules/IdentityAndOrganizations/Routes/api.php)
- [MemberSessions.php](../../app/Modules/IdentityAndOrganizations/Services/MemberSessions.php)
- [PermissionCatalog.php](../../app/Modules/IdentityAndOrganizations/Services/PermissionCatalog.php)
- [RequestMemberContext.php](../../app/Modules/IdentityAndOrganizations/Services/RequestMemberContext.php)
- [identity.php](../../config/identity.php)
- [2026_12_03_120000_create_agency_identity_tables.php](../../database/migrations/2026_12_03_120000_create_agency_identity_tables.php)
- [identity-runtime-activation.md](../../docs/development/identity-runtime-activation.md)
- [useIdentitySession.js](../../resources/js/composables/useIdentitySession.js)
- [RegisterPage.vue](../../resources/js/features/auth/pages/RegisterPage.vue)
- [validateRegistration.js](../../resources/js/features/auth/validateRegistration.js)
- [identityApi.js](../../resources/js/services/identityApi.js)
- [IdentityWorkflowTest.php](../../tests/Feature/Modules/IdentityAndOrganizations/IdentityWorkflowTest.php)
- [IdentityPersistenceTest.php](../../tests/Feature/Postgres/IdentityPersistenceTest.php)
- [identityApi.test.js](../../tests/Frontend/identityApi.test.js)
- [identitySession.test.js](../../tests/Frontend/identitySession.test.js)
- [validateRegistration.test.js](../../tests/Frontend/validateRegistration.test.js)
- [UsesIsolatedIdentityDatabase.php](../../tests/Support/UsesIsolatedIdentityDatabase.php)
- [ResolveTrustedMemberContextTest.php](../../tests/Unit/Modules/IdentityAndOrganizations/ResolveTrustedMemberContextTest.php)

Pre-existing P1-07 review changes and its untracked decision test remain preserved separately. Original URS, accepted ADRs, dependencies and PostgreSQL guard code are unchanged. No commit, push, merge, credential/TLS/service change occurred. Only the approved migration wrote PostgreSQL schema/ledger state; no accounts were created and no PostgreSQL acceptance test ran.

## Owner-reported prior acceptance and next administration milestone — 2026-12-03

The owner now reports all ten prior manual checks passed: registration page, monochrome appearance, real studio registration, login, explicit agency list/selection, correct dashboard identity, refresh persistence, logout, post-logout access denial and mobile layout. This updates the prior pending browser-acceptance record as **owner-reported**, not independent automated verification.

The subsequent [agency administration milestone](agency-administration.md) preserves this workflow and records its separately approved backup/migration/initial-admin privilege upgrade/local activation. Existing credentials and PostgreSQL test approval remain unchanged. No complete Phase 1 acceptance is implied.
