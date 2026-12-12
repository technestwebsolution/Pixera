# Pixera identity runtime activation and acceptance

Latest security-update and release evidence: [2026-12-04 consolidated release-readiness report](release-readiness-2026-12-04.md). It supersedes this document's historical Laravel-advisory and deferred-PHPStan status, and contains the current Linux verification, exact production settings, migration and rollback procedure. It does not authorize deployment or activation.

Current source-correction status: see [the 2026-12-04 checkpoint](#authentication-verification-checkpoint-2026-12-04). It explicitly supersedes the older email-casing observation below; historical operational approvals and observations retain their original scope.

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

## Employee onboarding and recovery source milestone — 2026-12-03

### Authority, baseline and operational disposition

Current owner-authorized task: employee activation, existing/new identity invitation acceptance, password recovery/reset, signed email verification, provider-neutral SMTP source, Vue pages and automated tests. Richa owns implementation; Antigravity independent review remains pending. Manual browser acceptance is explicitly deferred by the owner and does not block independent source work.

Starting branch richa, HEAD 11f0eda, clean tree. Existing baseline independently executed here: 349 tests, 891 assertions. The authoritative original URS v1.0 Draft checksum matches DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B; source wording, accepted ADRs and deferred business decisions are preserved.

The owner answered **Keep database schema unchanged** to the proposed private-backup/migration request. Therefore **no live migration, backfill, token issuance, account mutation or SMTP sending is authorized or executed here**. No new private backup was created. The new migration remains source only; prior migration approvals do not extend to it. The separate proposed email-link possession policy remains pending, not approved by synthetic test settings.

New lifecycle runtime routes remain unregistered by default. Existing registration/login, agency context, dashboard, settings, employee management and role administration remain enabled under their earlier approval. Private environments, credentials, APP_KEY, PostgreSQL services and PGSQL_TEST_APPROVED=no remain unchanged.

### Employee activation and invitation acceptance source

[AcceptAgencyInvitation](../../app/Modules/IdentityAndOrganizations/Actions/AcceptAgencyInvitation.php) and [IssueInvitationMessage](../../app/Modules/IdentityAndOrganizations/Services/IssueInvitationMessage.php) extend the existing invitation model; there is no competing invitation/identity system.

Activation and invitation tokens are cryptographically random, hashed with explicit purpose and invitation binding, expiring, rotated on resend/revocation and consumed atomically. A server-keyed authority digest binds invitation/agency/intended user/current recipient email/pending membership/inviter/expiry/roles/original capability ceiling. Legacy placeholder hashes lack this authority and cannot be redeemed; future activation requires an explicitly authorized resend.

Consumption locks the agency, global identity and invitation, revalidates current agency/inviter/membership/roles, rejects increased privileges and modified authority, and preserves last-administrator continuity. PostgreSQL lock contention/concurrent consumption remains unverified; SQLite passing is not a PostgreSQL concurrency certification.

For new identities, valid proof under the separately approved email-link policy would establish the employee's own native-hashed password, activate only the already-intended pending membership, verify the proven current email and consume the invitation. Pending-membership role removals cannot be silently undone. Explicit administrative deactivation of a pending membership also revokes its outstanding invitations in the same agency transaction, preventing an old link from undoing that decision. Simulated transport, merely knowing an email, or the existing local self-registration exception never activates an employee.

Existing identities must authenticate as the stored intended user and explicitly accept the purpose-bound invitation. Their credentials, unrelated memberships and global identity remain unchanged. No email/phone matching creates access. Duplicate membership creation is rejected. Successful acceptance clears old selected context and regenerates the session; agency choice remains explicit.

Revoked/expired pending onboarding can be reissued as a distinct historical invitation for the same already-pending membership without duplicating users or resurrecting the revoked grant. Unauthorized active-user or removed-membership linking remains rejected.

### Password recovery and session security source

[RecoverIdentityPassword](../../app/Modules/IdentityAndOrganizations/Actions/RecoverIdentityPassword.php) uses the native users password broker and its hashed, expiring reset tokens. The implementation explicitly supports the existing database/users/password_reset_tokens configuration and rejects alternate providers, stores or connections before querying them.

Requests return the same generic HTTP 202 message for active, pending, unknown and request-processing failure outcomes; it confirms neither existence nor delivery. Native broker timeboxing/throttling and per-IP/per-email request limits reduce abuse. No constant-time network guarantee is claimed. Pending identities are excluded from recovery so reset cannot bypass activation.

Reset requires approved proof and current intended-user/purpose/transport metadata. Identity and token-row locks protect native broker consumption. Successful reset rotates remember credentials, changes only that identity's password, deletes its database sessions on the approved default connection and leaves agency memberships/roles unchanged. It does not verify email or authenticate automatically. The current request session is invalidated and CSRF regenerated.

[MemberSessions](../../app/Modules/IdentityAndOrganizations/Services/MemberSessions.php) now seeds Sanctum's native password-hash marker immediately at login, closing the window before the first protected request. Existing protected boundaries revalidate that marker. Alternate session connections fail closed rather than receiving unapproved database writes.

### Signed email verification source

[VerifyIdentityEmail](../../app/Modules/IdentityAndOrganizations/Actions/VerifyIdentityEmail.php) uses native temporary signed relative routes plus a hashed, one-use nonce ledger bound to user and current email. Resend invalidates the previous nonce; expired, altered, already-used, simulated or email-substituted links are rejected. The public proof endpoint verifies only the intended active identity's email and grants no session, membership, role or agency context.

The signed relative URL travels inside the email link's fragment. Vue immediately removes the fragment from browser history and submits proof only in the CSRF-protected POST body after explicit confirmation. Opening or prefetching an email link never consumes it. Link origin comes from trusted APP_URL, with HTTPS required outside explicitly local/testing environments.

The approved local-development exception for existing self-registered agency accounts remains unchanged. It is not evidence of verified email and does not extend to employee activation.

### Delivery source and confidentiality

[DeliverIdentityMail](../../app/Modules/IdentityAndOrganizations/Jobs/DeliverIdentityMail.php) is dispatched after commit and implements Laravel ShouldBeEncrypted. The persisted queue payload containing confidential link material is encrypted. No raw token is stored in invitation/reset/verification rows, ordinary responses or audit entries. In-memory trusted code can necessarily access delivery material; redacted debug output is not a claim of protection against deliberate extraction. Never log jobs, mailables, complete links or credentials.

[LifecycleMailDelivery](../../app/Modules/IdentityAndOrganizations/Services/LifecycleMailDelivery.php) uses Laravel's named SMTP mailer and neutral [HTML](../../resources/views/mail/identity-lifecycle.blade.php)/[text](../../resources/views/mail/identity-lifecycle-text.blade.php) templates. The existing typed simulated delivery boundary remains unchanged and is reused for invitation/recovery simulations; verification simulation records no external dispatch. Its receipt never stands in for identity proof.

Sending requires lifecycle activation, explicit email-link policy approval, explicit SMTP sending permission and SMTP mode. SMTP must use smtp/STARTTLS or smtps, require TLS and leave MAIL_URL empty to prevent overriding reviewed transport options. No log/failover mailer receives identity secrets. Timeout is bounded. Exceptions are sanitized; stale/superseded work and already-accepted work are not resent. Transport exceptions mark failed/unknown outcomes; unexpected processing failures have bounded queue retry/backoff. At-least-once delivery and uncertain network outcomes can still produce duplicate emails, but token consumption remains single use. No actual email was sent in this task.

States are honest: simulated means no email/proof; pending means awaiting transport processing (enqueue/worker health still requires operational verification); transport_accepted means SMTP acceptance, not recipient delivery; failed means failed or uncertain outcome. Proof additionally requires redemption of the correct confidential link under an approved policy. Disabling proof approval stops consumption; changing sending mode alone does not revoke previously accepted transport evidence.

Global identity security events reuse the existing audit table with nullable agency attribution; they are not copied into unrelated agencies. Agency audit endpoints remain tenant filtered and cannot expose global recovery/verification history. Events contain actor/target/purpose/status identifiers, never passwords, hashes, tokens, CSRF/session IDs, complete links or SMTP values. Rejected invitations are audited where an actual target is known.

### Prepared API and Vue pages

These six POST endpoints are source-ready and **not registered in the current runtime** because lifecycle activation remains false:

| Endpoint under /api/v1 | Boundary |
| --- | --- |
| auth/activation | Purpose-bound activation proof; validated employee password; no automatic login |
| auth/invitations/{invitation}/accept | Intended Sanctum identity plus invitation proof; no implicit agency selection |
| auth/password/forgot | Generic response; account/IP rate limits; no existence disclosure |
| auth/password/reset | Native broker plus explicit purpose/identity/transport proof |
| auth/email/verification-notification | Generic verification request/resend with throttling |
| auth/email/verify | Signed current-email proof plus hashed one-use nonce; no membership grant |

All use existing web/session CSRF protection, bounded validation and safe JSON errors. Consumption is separately proof-gated; malformed tokens, privilege fields and internal database failures never produce usable context.

[IdentityLifecyclePage](../../resources/js/features/auth/pages/IdentityLifecyclePage.vue) renders real forgot/reset/activation/acceptance/verification pages and success/expired-link states, backed by the [testable composable](../../resources/js/composables/useIdentityLifecycle.js). Existing shared monochrome components are reused without dependencies or a frontend redesign. Forms prevent duplicate submits, clear passwords after completion/failure/unmount and show success only after an actual successful API response.

Proof stays in memory and is cleared on consumption/navigation. Nothing stores passwords or tokens in localStorage/sessionStorage. Existing-user sign-in and invitation acceptance are distinct explicit actions. Current server capability gates determine availability; the browser never authorizes tenant access.

Prepared URLs are http://pixera.test/forgot-password, /reset-password, /activate, /accept-invitation and /verify-email. Without the separately approved schema/runtime/proof/sending prerequisites, these show truthful unavailable/invalid-link states. Password/verification links require their confidential email fragments; do not paste them into chat. Login exposes recovery/verification navigation only once the backend lifecycle runtime is available. Employee/invitation pages report the actual onboarding and delivery status.

### Proposed schema, deliberately unexecuted

[2026_12_03_160915_add_identity_lifecycle_support.php](../../database/migrations/2026_12_03_160915_add_identity_lifecycle_support.php) adds invitation purpose/authority/transport metadata, intended identity and transport metadata to the native password-reset table, the one-use verification ledger and nullable global audit agency attribution. Existing migrations were not modified. Down refuses automatic destructive rollback.

Read-only preflight verified PostgreSQL 17.4, storix/public at 127.0.0.1:5432, one existing user/agency/membership, zero invitations and the previously applied administration migration. The connection remains privileged/non-TLS local, unchanged. The owner declined the new migration; no backup or schema/data mutation occurred. Existing records are preserved by this execution's absence of live writes. No PostgreSQL integration/concurrency test was run and the isolated testing approval remains no.

For a later separately authorized operational execution only:
~~~powershell
php artisan migrate --database=pgsql --path=database/migrations/2026_12_03_160915_add_identity_lifecycle_support.php --no-interaction
~~~
Do not run it under the present decision. Verify target, pending migration and private recovery arrangements again before any later approval. Never use migrate:fresh, db:wipe, drops, truncation or an unreviewed rollback.

### Exact future SMTP configuration and approvals

Configure only in the ignored private local environment or approved deployment secret store; never paste passwords into chat. No provider is selected here.

| Setting | Required future configuration |
| --- | --- |
| MAIL_HOST | Approved SMTP provider/server hostname |
| MAIL_PORT | Provider-approved TLS port, typically 587 for required STARTTLS or 465 for implicit TLS |
| MAIL_SCHEME | smtp for required STARTTLS, or smtps for implicit TLS |
| MAIL_REQUIRE_TLS | true; do not disable certificate validation |
| MAIL_USERNAME / MAIL_PASSWORD | Credentials configured privately |
| MAIL_FROM_ADDRESS / MAIL_FROM_NAME | Approved sender identity and Pixera name |
| MAIL_URL | Empty; credential-bearing DSN override is not supported by this boundary |
| APP_URL | Canonical application origin; HTTPS outside local/testing |
| QUEUE_CONNECTION | Approved durable worker connection; identity jobs are encrypted and dispatched after commit |

The coordinator explicitly uses the named smtp mailer; it never uses the log mailer for identity messages. MAIL_MAILER can remain at its existing default for unrelated application messages unless separately reviewed. A running queue worker is required for asynchronous delivery; do not start one for this milestone or send a test email without operational authorization.

Keep these defaults unchanged now:
~~~dotenv
PIXERA_IDENTITY_LIFECYCLE_ENABLED=false
PIXERA_EMAIL_LINK_PROOF_APPROVED=false
PIXERA_SMTP_SENDING_ENABLED=false
PIXERA_IDENTITY_DELIVERY_MODE=simulated
PIXERA_EMAIL_VERIFICATION_MINUTES=60
~~~
After a future approved/applied schema migration, separate proof-policy approval, approved SMTP/provider/sender/region/credential arrangements and external-sending authorization, a controlled execution may enable the appropriate flags and worker. Source tests that enable these flags with mail fakes are not owner approval. Native reset expiration/throttle remain the existing 60 minutes/60 seconds; verification 60 minutes and invitation 48 hours are configurable implementation defaults, not new business retention commitments.

### Verification evidence, deferred work and review

Final automated results and exact task file inventory are appended below. The opt-in existing SQLite guard verifies APP_ENV=testing, uncached configuration, :memory:, sqlite and no DB_URL before RefreshDatabase. Both profiles force new runtime/proof/sending flags off in server/env namespaces. Tests opt in only with isolated synthetic fixtures and mail/queue fakes. Actual encrypted queue storage is tested against isolated SQLite, not the live queue database.

Manual browser acceptance is deferred by owner instruction, not required again during source implementation. Live activation, invitation acceptance, email verification, password-reset delivery, SMTP connectivity/recipient delivery and PostgreSQL concurrency are not claimed operational or verified. PHPStan remains deferred; no configuration recovery or bypass occurred.

Antigravity should independently review the complete diff: purpose/identity/agency binding, authority snapshots, pending membership role changes, native broker locking/metadata, session/remember-token invalidation, signed nonce replay/resend, public request enumeration controls, global audit isolation, encrypted queues, after-commit delivery, strict TLS/origin checks, sanitized failures, stale jobs, fragment clearing and absence of browser credential persistence. Re-run isolated tests/build and perform approved PostgreSQL/SMTP/browser verification only after the separate gates are satisfied.

This advances source for the applicable M01 P1-06/07/09/10/12/13/14 scope. Full Phase 1 acceptance, live employee onboarding, real delivery, hosted CI, independent review and other platform/module/release work remain incomplete. No commit, push, merge, branch change or source archive regeneration is authorized here.

**PIXERA — EMPLOYEE ONBOARDING AND ACCOUNT RECOVERY IMPLEMENTED, ACTIVATION GATES REMAIN**

### Final executed quality evidence — 2026-12-03

All commands below were executed during this milestone. Laravel-booting commands used the established uncached testing environment, in-memory SQLite, array cache/session/mail, null logs and disabled operational flags; only explicit synthetic fixtures enable lifecycle behavior.

| Command/check | Actual result | Exit code |
| --- | --- | --- |
| PHP syntax for every changed/new non-Blade PHP file | Passed | 0 |
| php vendor/bin/pest tests/Feature/Modules/IdentityAndOrganizations/IdentityLifecycleTest.php --configuration=phpunit.xml --compact | 54 passed, 368 assertions | 0 |
| php vendor/bin/pest --configuration=phpunit.xml --compact | 404 passed, 1,277 assertions | 0 |
| php vendor/bin/pint --test | Passed | 0 |
| node --test tests/Frontend/*.test.js | 59 passed, zero failures | 0 |
| npm run build | Passed; 43 modules transformed; production manifest/assets generated | 0 |
| composer validate --strict | Passed | 0 |
| composer check-platform-reqs | Passed with installed PHP 8.5.13 | 0 |
| composer audit --locked --no-interaction | Zero known advisories at execution | 0 |
| git diff --check | Passed | 0 |

The full backend result increases from the executed 349-test/891-assertion baseline to 404/1,277; frontend coverage increases from 43 to 59 tests. New synthetic coverage includes token purpose/identity/tenant/authority binding, replay/resend/expiry/revocation, role changes, broker metadata and session invalidation, signed verification nonces, encrypted queue payloads, safe TLS failures and actual frontend request state. Four rendering regressions first demonstrated broken plaintext URL escaping and now verify exact trusted links in both mail formats. A cancellation regression first returned HTTP 200 instead of the expected 422; the corrected pending-membership deactivation revokes the outstanding invitation and the test now passes.

Composer manifests/lockfiles and installed dependencies were not changed. Composer results remain valid for these unchanged inputs. PHPStan is explicitly deferred; the missing configuration was not recovered. No PostgreSQL integration/concurrency, real SMTP or browser acceptance result is claimed. Manual browser testing remains deferred by the owner.

### Employee lifecycle file inventory

This milestone modifies 32 tracked files and creates 28 source/test files, listed below. Generated production assets are ignored build output, not additional tracked source changes. No files are staged.


**Modified**

- [.env.example](../../.env.example)
- [app/Modules/IdentityAndOrganizations/Actions/ManageEmployees.php](../../app/Modules/IdentityAndOrganizations/Actions/ManageEmployees.php)
- [app/Modules/IdentityAndOrganizations/Actions/ManageInvitations.php](../../app/Modules/IdentityAndOrganizations/Actions/ManageInvitations.php)
- [app/Modules/IdentityAndOrganizations/Http/Resources/InvitationResource.php](../../app/Modules/IdentityAndOrganizations/Http/Resources/InvitationResource.php)
- [app/Modules/IdentityAndOrganizations/Models/AgencyInvitation.php](../../app/Modules/IdentityAndOrganizations/Models/AgencyInvitation.php)
- [app/Modules/IdentityAndOrganizations/Providers/IdentityServiceProvider.php](../../app/Modules/IdentityAndOrganizations/Providers/IdentityServiceProvider.php)
- [app/Modules/IdentityAndOrganizations/Routes/api.php](../../app/Modules/IdentityAndOrganizations/Routes/api.php)
- [app/Modules/IdentityAndOrganizations/Services/AgencyAudit.php](../../app/Modules/IdentityAndOrganizations/Services/AgencyAudit.php)
- [app/Modules/IdentityAndOrganizations/Services/MemberSessions.php](../../app/Modules/IdentityAndOrganizations/Services/MemberSessions.php)
- [bootstrap/app.php](../../bootstrap/app.php)
- [config/identity.php](../../config/identity.php)
- [config/mail.php](../../config/mail.php)
- [docs/development/agency-administration.md](../../docs/development/agency-administration.md)
- [docs/development/foundation-approval.md](../../docs/development/foundation-approval.md)
- [docs/development/identity-runtime-activation.md](../../docs/development/identity-runtime-activation.md)
- [docs/development/phase-1-implementation-plan.md](../../docs/development/phase-1-implementation-plan.md)
- [docs/development/phase-1-readiness-checklist.md](../../docs/development/phase-1-readiness-checklist.md)
- [docs/development/quality-gates.md](../../docs/development/quality-gates.md)
- [docs/requirements/decision-register.md](../../docs/requirements/decision-register.md)
- [docs/testing/testing-strategy.md](../../docs/testing/testing-strategy.md)
- [phpunit.pgsql.xml](../../phpunit.pgsql.xml)
- [phpunit.xml](../../phpunit.xml)
- [resources/js/App.vue](../../resources/js/App.vue)
- [resources/js/composables/useIdentitySession.js](../../resources/js/composables/useIdentitySession.js)
- [resources/js/features/administration/components/EmployeeForm.vue](../../resources/js/features/administration/components/EmployeeForm.vue)
- [resources/js/features/administration/pages/AdministrationPage.vue](../../resources/js/features/administration/pages/AdministrationPage.vue)
- [resources/js/features/auth/pages/LoginPage.vue](../../resources/js/features/auth/pages/LoginPage.vue)
- [resources/js/features/auth/validateRegistration.js](../../resources/js/features/auth/validateRegistration.js)
- [resources/js/services/identityApi.js](../../resources/js/services/identityApi.js)
- [resources/views/app.blade.php](../../resources/views/app.blade.php)
- [routes/web.php](../../routes/web.php)
- [tests/Feature/ExampleTest.php](../../tests/Feature/ExampleTest.php)

**Created**

- [app/Modules/IdentityAndOrganizations/Actions/AcceptAgencyInvitation.php](../../app/Modules/IdentityAndOrganizations/Actions/AcceptAgencyInvitation.php)
- [app/Modules/IdentityAndOrganizations/Actions/RecoverIdentityPassword.php](../../app/Modules/IdentityAndOrganizations/Actions/RecoverIdentityPassword.php)
- [app/Modules/IdentityAndOrganizations/Actions/VerifyIdentityEmail.php](../../app/Modules/IdentityAndOrganizations/Actions/VerifyIdentityEmail.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/IdentityLifecycleController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/IdentityLifecycleController.php)
- [app/Modules/IdentityAndOrganizations/Http/Middleware/RequireIdentityProof.php](../../app/Modules/IdentityAndOrganizations/Http/Middleware/RequireIdentityProof.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/AcceptInvitationRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/AcceptInvitationRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/ActivateEmployeeRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/ActivateEmployeeRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/EstablishPasswordRules.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/EstablishPasswordRules.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/IdentityEmailRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/IdentityEmailRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/ResetIdentityPasswordRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/ResetIdentityPasswordRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/VerifyIdentityEmailRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/VerifyIdentityEmailRequest.php)
- [app/Modules/IdentityAndOrganizations/Jobs/DeliverIdentityMail.php](../../app/Modules/IdentityAndOrganizations/Jobs/DeliverIdentityMail.php)
- [app/Modules/IdentityAndOrganizations/Mail/IdentityLifecycleMail.php](../../app/Modules/IdentityAndOrganizations/Mail/IdentityLifecycleMail.php)
- [app/Modules/IdentityAndOrganizations/Services/IdentityLifecycleGate.php](../../app/Modules/IdentityAndOrganizations/Services/IdentityLifecycleGate.php)
- [app/Modules/IdentityAndOrganizations/Services/InvitationAuthority.php](../../app/Modules/IdentityAndOrganizations/Services/InvitationAuthority.php)
- [app/Modules/IdentityAndOrganizations/Services/IssueInvitationMessage.php](../../app/Modules/IdentityAndOrganizations/Services/IssueInvitationMessage.php)
- [app/Modules/IdentityAndOrganizations/Services/LifecycleMailDelivery.php](../../app/Modules/IdentityAndOrganizations/Services/LifecycleMailDelivery.php)
- [app/Modules/IdentityAndOrganizations/Services/RevokeIdentitySessions.php](../../app/Modules/IdentityAndOrganizations/Services/RevokeIdentitySessions.php)
- [database/migrations/2026_12_03_160915_add_identity_lifecycle_support.php](../../database/migrations/2026_12_03_160915_add_identity_lifecycle_support.php)
- [resources/js/composables/useIdentityLifecycle.js](../../resources/js/composables/useIdentityLifecycle.js)
- [resources/js/features/auth/identityLifecycle.js](../../resources/js/features/auth/identityLifecycle.js)
- [resources/js/features/auth/pages/IdentityLifecyclePage.vue](../../resources/js/features/auth/pages/IdentityLifecyclePage.vue)
- [resources/js/features/auth/validatePassword.js](../../resources/js/features/auth/validatePassword.js)
- [resources/views/mail/identity-lifecycle-text.blade.php](../../resources/views/mail/identity-lifecycle-text.blade.php)
- [resources/views/mail/identity-lifecycle.blade.php](../../resources/views/mail/identity-lifecycle.blade.php)
- [tests/Feature/Modules/IdentityAndOrganizations/IdentityLifecycleReadinessTest.php](../../tests/Feature/Modules/IdentityAndOrganizations/IdentityLifecycleReadinessTest.php)
- [tests/Feature/Modules/IdentityAndOrganizations/IdentityLifecycleTest.php](../../tests/Feature/Modules/IdentityAndOrganizations/IdentityLifecycleTest.php)
- [tests/Frontend/identityLifecycle.test.js](../../tests/Frontend/identityLifecycle.test.js)

Final preservation/link review: 245 baseline files outside this authorized change set match their captured SHA-256 values, including private profiles, dependencies, original identity code and accepted ADRs. The original URS checksum matches the recorded authoritative value. PGSQL_TEST_APPROVED remains no. All 355 internal links and 35 referenced anchors in the changed Markdown documents resolve; all 60 changed/new text files pass whitespace checks. The complete tracked diff and untracked source inventory were reviewed; no changes are staged.

## Authentication verification checkpoint (2026-12-04)

**Scope and baseline.** The actual repository is D:/Technest web solution/Pixera, branch `richa`, HEAD `32e98fe` (current UI changes), with a clean working tree at entry. The reported `integration/pixera-auth-runtime` branch was not checked out, compared as though active, or merged. Existing committed dashboard, registration-verification and platform source was preserved. This is a focused implementation/verification checkpoint, not another foundation audit or independent acceptance of this patch.

### PHPUnit bootstrap evidence

The reported missing vendor/autoload.php failure is **not reproducible in this checkout**. The file is present (748 bytes), readable, and directly loads successfully. Its inspected ACL grants read/execute and contains no observed denying entry. Pest and PHPUnit proxy executables are readable. CLI PHP is 8.5.13 from Herd, Composer 2.11.2, Pest 5.3.7 and PHPUnit 13.4.7. Installed metadata matches all 136 locked packages; Composer's safe install preview reports nothing to install/update/remove. No Composer installation, autoload regeneration or dependency change was necessary.

The unchanged phpunit.xml bootstrap is vendor/autoload.php. Installed PHPUnit's XML loader resolves that relative to the XML file directory, not blindly to the shell working directory. Both the normal configuration invocation and an absolute configuration/test-path invocation execute successfully. The desktop-provided old Storix workspace directory does not exist, while explicit commands in Pixera work. That is evidence of stale workspace metadata, **not proof of the historical PHPUnit invocation's cause**; its original command/runner location is unavailable. No bootstrap/XML, vendor or filesystem permission correction was invented. Use the verified Pixera working directory and established process-only test isolation.

### Authentication behavior verified

Registration retains native password hashing and transactional global user/agency/first-admin/role/audit creation. It returns a success response without authenticating the new identity, setting email verification, selecting an agency or claiming delivery. Its post-registration verification request runs only when the lifecycle gate is enabled; a processing failure is sanitized and does not pretend verification succeeded. Disabled SMTP and simulated delivery never establish ownership or send external mail in the verified tests.

Existing tests cover signed identity/email/nonce/expiry binding, one-use verification, changed-address/tampered/expired/simulated rejection, safe unknown/incorrect login failures, session regeneration, logout/CSRF rotation, explicit selection even for one agency, foreign/inactive/revoked context and repository failure. The local unverified-login exception remains restricted to the actual local environment; setting its flag in production/testing is insufficient. No private activation flags were changed.

### Five targeted security corrections

| Confirmed source gap | Implemented correction and evidence |
| --- | --- |
| Inactive role reactivation could restore permissions the editor cannot delegate | Revalidate the role's retained permissions when status transitions to active without replacement permission keys. An isolated API probe returned 200 before correction; it now returns 403 and leaves the role inactive. Existing authorized role-management tests pass. |
| Last-admin continuity counted a user barred from signing in | Share the existing native-login identity eligibility rule with administrator continuity. Unverified backups no longer count outside the approved local exception. Two negative cases previously returned 200; both now reject and roll back. The older successful platform-edit fixture explicitly verifies its administrator so it still represents a legitimate editable agency. |
| Inconsistent global email casing could duplicate identities or fail legitimate lookups | The new [IdentityEmails](../../app/Modules/IdentityAndOrganizations/Services/IdentityEmails.php) boundary canonicalizes new registration/invitation/provisioning writes, resolves unchanged legacy addresses consistently, and rejects ambiguous matches. Registration rejects case variants without merging; native member/platform login still verifies passwords through Laravel. Recovery, verification and invitations retain the stored identity/recipient email and require their existing proof gates. Tests cover mixed-case registration/login, legacy preservation, ambiguous login rejection and correct lifecycle recipient attribution. |
| Platform membership list/detail reads released records without audit evidence | Record the actual platform actor, agency and list/detail target before returning data. Audit persistence failure produces 503 with no data response. Both endpoints and their failure cases have API regressions; permission and tenant predicates remain unchanged. |
| Scanner treated legitimate expressions/declarations as hardcoded secrets | Correct complete-key boundaries and bounded validation-array parsing; classify dynamic references, public validation text, redaction and narrowly identified source metadata. Explicit synthetic test vectors retain a scoped convention with known-private-value checks taking precedence. Actual source checkers and the expanded regression suite pass; see [scanner scope and limitations](source-export-security.md#phase-1-source-declaration-corrections-2026-12-04). |

**Email compatibility clarification.** This explicitly supersedes the earlier milestone note that new email values were not lowercased. New writes at the implemented identity entry points use trimmed, case-folded email. Existing stored email, user IDs, agency relationships, password hashes and historical records are not rewritten or merged. Multiple legacy case variants fail closed; they require a separately controlled data review rather than automatic ownership selection. Current queries use LOWER(email) and retrieve at most two matching identities. The registration Action repeats the uniqueness invariant inside its transaction, including trusted callers that do not use HTTP validation. An interim numeric fallback introduced during this correction was caught with an invalid-ID fixture (200 before correction); no-match credentials now use Laravel's empty ID selection, and non-positive identity references fail closed. The negative regression now returns 401 without retaining authentication. PostgreSQL collation/Unicode behavior, expression indexing and any legacy-data/index migration remain unverified and require their normal database gate. Passing SQLite tests does not certify those PostgreSQL behaviors.

### Final local evidence and dashboard preservation

The final default SQLite run passes **458 tests / 1,540 assertions**, up from the inspected 447/1,474 baseline; eleven new regression cases account for the increase. The focused new cases pass eleven tests / 66 assertions. The full native Node suite passes **90 tests**. Production build passes with Vite 8.3.8 and 64 transformed modules. All 17 task-owned PHP files pass syntax checks; Pint check-only passes after explicit-file formatting. Composer validation/platform/install-preview pass; installed/locked packages match 136/136.

Both source checkers pass (354 current files; 353 tracked files). Export/security checks pass **408**, retaining the original 330 and adding policy/real-entry-point tests. The temporary fixture suite verifies current/tracked checker and exporter exit codes without regenerating the project's archive. Directory-junction coverage passes; Windows file-symlink creation remains unavailable due to host privileges. No privilege change was attempted.

The dashboard redesign already exists in this baseline: floating monochrome sidebar, actual agency branding/role, responsive navigation, checklist, common period filter, four unknown-value summaries and honest unavailable scheduling/actions. It was preserved and build/regression tested, rather than redesigned again. Existing query-budget tests enforce at most two permission queries even with additional roles; client tests verify reuse of the complete workspace response without an extra dashboard request. Current bundle output is entry JavaScript 51.86 kB plus shared Vue runtime 62.01 kB; deferred dashboard page/layout chunks are 11.69/12.02 kB and application CSS is 50.82 kB. No live latency measurement is claimed.

A fresh browser-helper attempt failed before opening a page with OS error 267. Screenshots, live desktop/mobile interaction and console checks are **NOT VERIFIED**. The approved reference image files were not available; their local paths were requested. No replacement design or screenshot-fidelity claim was invented. Permanent full-stack/design/component/performance rules already exist in AGENTS.md, its maintained guideline and [frontend standards](frontend-standards.md#owner-approved-delivery-and-performance-standards); they remain unchanged.

### Remaining gates

- Composer still reports one High Laravel advisory, PKSA-7567-ypy7-f3yn / CVE-2026-142610, affecting locked Laravel 13.43.0. A separately authorized dependency patch is required; this request prohibited version changes.
- PHPStan remains deferred because the verified configuration is absent; no recovery or bypass was attempted.
- Live PostgreSQL verification, pending lifecycle schema/activation, approved proof/SMTP delivery, hosted CI and independent review of this patch remain separate gates. PGSQL_TEST_APPROVED remains no. No development/PostgreSQL connection, live migration, real identity, email or session was created here.
- No production readiness, complete Phase 1 acceptance or independent Antigravity approval follows from these local results.

Manual routes, using only the existing approved local runtime and accounts: /register, /login, /agencies and /dashboard. Production activation, pending schema changes and real delivery remain separate operations. Existing owner-reported browser evidence remains historical, not a newly executed browser test.

### Checkpoint file inventory

One file created and 24 existing files modified. All files outside this authorized set retain their baseline hashes; this includes private environments, vhost.txt, existing UI/theme source, accepted ADRs, dependency manifests/locks, migrations, test safeguards and permanent instruction files. Nothing is staged, committed, pushed, merged or switched.

~~~text
app/Modules/IdentityAndOrganizations/Actions/ManageAgencyRoles.php
app/Modules/IdentityAndOrganizations/Actions/ManageInvitations.php
app/Modules/IdentityAndOrganizations/Actions/RecoverIdentityPassword.php
app/Modules/IdentityAndOrganizations/Actions/RegisterAgency.php
app/Modules/IdentityAndOrganizations/Actions/VerifyIdentityEmail.php
app/Modules/IdentityAndOrganizations/Http/Requests/RegisterAgencyRequest.php
app/Modules/IdentityAndOrganizations/Providers/IdentityServiceProvider.php
app/Modules/IdentityAndOrganizations/Repositories/EloquentPlatformDirectory.php
app/Modules/IdentityAndOrganizations/Services/AgencyAdministration.php
app/Modules/IdentityAndOrganizations/Services/MemberSessions.php
app/Modules/IdentityAndOrganizations/Services/PlatformSessions.php
app/Modules/IdentityAndOrganizations/Services/ProvisionPlatformAdministrator.php
docs/development/frontend-standards.md
docs/development/identity-runtime-activation.md
docs/development/quality-gates.md
docs/development/source-export-security.md
docs/testing/testing-strategy.md
scripts/source-export-policy.ps1
scripts/test-source-export.ps1
tests/Feature/Modules/IdentityAndOrganizations/AgencyAdministrationTest.php
tests/Feature/Modules/IdentityAndOrganizations/IdentityLifecycleTest.php
tests/Feature/Modules/IdentityAndOrganizations/IdentityWorkflowTest.php
tests/Feature/Modules/IdentityAndOrganizations/PlatformAdministrationTest.php
tests/Frontend/identityLifecycle.test.js
app/Modules/IdentityAndOrganizations/Services/IdentityEmails.php
~~~

Read-only branch follow-up: integration/pixera-auth-runtime points to 9f1fd3c and is an ancestor of the active HEAD. Its five reviewed baseline security paths are identical to active HEAD before this task's working-tree corrections. The reported fixes therefore were not present on that inactive branch either. This task's patch remains unstaged on richa; no integration, branch switch or separate-worktree modification was performed.

## Redis/Horizon and SMTP integration — 2026-12-04

Work continues on `richa`, preserving the pending development corrections. The authentication integration branch is already an ancestor of `richa`; its registration verification initiation is retained. Registration now tells the user to verify before signing in. SMTP transport exceptions persist a failed delivery status and throw a sanitized queue exception, allowing the existing three attempts/backoff to run. Retries still recheck current token, invitation authority, agency, recipient and expiry; already accepted deliveries remain idempotent.

Horizon 5.52.0 and its two additional dependencies are taken from the existing Horizon integration work. Existing package versions, including the patched Symfony packages, are preserved. Redis enqueueing waits for transaction commit, polling blocks for at most five seconds, identity jobs time out at 30 seconds, Horizon at 60 seconds and Redis reservations at 90 seconds. The production supervisor handles the configured `REDIS_QUEUE` with at most two workers. Snapshot scheduling runs only in production with the Redis queue connection.

The Horizon web dashboard and APIs deny all users in every environment, including local. Queue inspection can reveal sensitive operational data; an operator authorization policy must be reviewed before opening these routes. CLI workers operate independently of dashboard access.

The owner reports Resend SMTP configured on Hostinger for the verified `pixera.in` domain and `info@pixera.in` sender. The existing named SMTP mailer supports this without a Resend SDK. Resend documents `smtp.resend.com`, username `resend`, implicit TLS on port 465 (`MAIL_SCHEME=smtps`) or STARTTLS on 587 (`MAIL_SCHEME=smtp`). Keep TLS required, MAIL_URL empty and credentials private. See [Resend SMTP](https://resend.com/docs/send-with-smtp). No private environment, credentials, APP_KEY, Vhost or production settings were changed or inspected by this integration task.

### Hostinger operator handoff (commands not executed)

Run from the reviewed release directory on Linux with `redis`, `pcntl` and `posix` PHP extensions. Production dependency installation must pass normal platform checks; the two extension exclusions used for Windows-only local tests must never be used for deployment.

```bash
composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts
composer check-platform-reqs --no-dev
php artisan package:discover --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan horizon:terminate
php artisan horizon:status
```

Configure the process manager to keep `php artisan horizon` running as the application user from that release directory; graceful deployment termination relies on that manager restarting it. Run `php artisan schedule:run` every minute for snapshots. Do not run a second default-queue worker alongside Horizon. No new schema changes are introduced here; verify the existing identity lifecycle migrations against the intended production ledger before activation and do not reset or roll back populated tables.

Required operational settings are the existing identity runtime/lifecycle/proof/SMTP flags enabled, delivery mode `smtp`, both local bypass/onboarding flags disabled, `QUEUE_CONNECTION=redis`, `REDIS_CLIENT=phpredis`, matching Redis queue/Horizon connection and environment-specific prefixes. Preserve configured Redis credentials and database separation. Use HTTPS APP_URL, production environment, debug off and secure HTTP-only session cookies. These are review instructions, not an authorization to edit production ENV.

Live SMTP receipt, Redis push/pop and Linux Horizon supervisor execution remain unverified here: tests fake mail and use isolated in-memory SQLite, and this Windows host has neither a loopback Redis listener nor Linux process-control extensions. Review the current Composer audit High Laravel advisory (PKSA-7567-ypy7-f3yn / CVE-2026-142610) before production release; this task does not silently update the framework. Configured PHPStan remains unavailable because the previously deferred configuration file is absent.

Executed verification for this integration: complete isolated SQLite Pest suite passed **462 tests / 1,575 assertions**; focused identity/Horizon suite passed **60 tests / 418 assertions**. The native frontend suite passed **90 tests**, with its nine session tests rerun after the registration-copy correction. Production Vite build, explicit-file Pint, Composer strict validation, PHP syntax and whitespace checks passed. Existing locked package versions were compared with HEAD: zero changes; only the three Horizon integration packages were added. Source-security scanning passed 357 current tracked/non-ignored files. Mail tests do not claim real Resend delivery or mailbox receipt. No commit, push, branch switch or release was performed.

Synthetic source-export/security regressions passed **408 checks** outside the sandbox after its link-fixture creation was denied inside the sandbox. Parent-link rejection passed; file-symlink coverage remains unavailable under host privileges. No production data or real credentials were used in those fixtures.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
