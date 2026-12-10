# Pixera platform administration — source milestone

## Status and authority — 2026-12-03

**PIXERA — SUPER ADMIN PLATFORM SOURCE IMPLEMENTED, RUNTIME ACTIVATION PENDING**

The owner authorized P1-11 backend, incremental schema source, provisioning, explicit platform agency/membership management, settings, audit, Vue and isolated tests. Richa owns development; independent Antigravity review remains required. Manual browser acceptance is deferred. No further developer handoff or repetition of these owner approvals is required.

Starting repository: D:/Technest web solution/Pixera, branch richa, HEAD 11f0eda. The tree already contained the 60-file employee-lifecycle milestone; those changes were preserved. The original local URS v1.0 Draft SHA-256 was verified as DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B. Independent-copy comparison remains an integration gate, not a completed verification. Original URS wording, five accepted ADRs and prior decision history are unchanged.

The URS role table identifies SaaS Super Admin as managing the platform and agencies. This specific owner instruction authorizes bounded nonmember platform management through a distinct P authority boundary. It does not turn platform authority into an agency membership, revise accepted ADR text, authorize general tenant-data access or enable impersonation. Ordinary A context continues to follow [ADR-004](../architecture/decisions/ADR-004-shared-database-multi-tenancy.md). See the historical [foundation approvals](foundation-approval.md), [agency administration](agency-administration.md) and [lifecycle runbook](identity-runtime-activation.md).

## Operational non-mutation

No connection to PostgreSQL, live migration, backup, provisioning, seeding, password reset, private environment edit, SMTP sending or worker activation was performed. Existing users, agencies, memberships, roles and settings were not changed by this execution. No live database comparison is claimed: preservation evidence is the absence of live operations, isolated test guards and unchanged private configuration hashes.

New source migration: [2026_12_03_172334_create_platform_administration_tables.php](../../database/migrations/2026_12_03_172334_create_platform_administration_tables.php). It was executed only by opted-in in-memory SQLite tests. It creates:

- platform_controls: singleton lock/bootstrap seal and five bounded settings.
- platform_administrators: unique global user reference, active/inactive/revoked state, provisioning channel, timestamps and revocation time.
- platform_admin_permissions: explicit constrained permission assignments, unique per administrator/capability.
- platform_audit_events: platform actor/authority, target and optional target agency, safe changes and timestamp.

Foreign keys restrict deletion. Permission constraints are frozen in the migration rather than importing a mutable future catalog. No default administrator or live permission seeding exists. The singleton settings row is structural initialization only. Automatic destructive down is refused; recovery requires an approved backup procedure or reviewed forward fix.

The earlier unapplied lifecycle migration remains unapplied and unapproved. A later platform migration must use its exact path so that this unrelated pending migration is not silently included. Platform audit persistence is separate from tenant audit visibility and does not depend on nullable global audit changes from that pending migration.

## Identity, authentication and session separation

[PlatformSessions](../../app/Modules/IdentityAndOrganizations/Services/PlatformSessions.php) uses the existing global User password and native web/Sanctum sessions. No second credential database, browser bearer token, public platform registration, hardcoded password, email/domain/ID shortcut or agency-role inference exists.

Platform sign-in clears the previous native session and selected agency context, verifies credentials plus current eligible platform authority, regenerates session/CSRF state, seeds Sanctum's native password-hash marker and establishes an explicit platform-context record. Every protected request verifies the exact principal/administrator pair, current identity/email/admin status and required capability. Stale/malformed/revoked platform context invalidates the affected session. Generic failures and independent account/IP throttles apply.

Only one authority context is supported per browser session. Platform context cannot select an agency context, even for a separate valid membership. Agency sign-in requires fresh credentials and clears platform context; platform sign-in clears agency context. Tabs share this cookie/session, so switching or logout can invalidate the other tab. Logout invalidates the native session and regenerates CSRF; audit failure cannot retain the session.

[PlatformAccess](../../app/Modules/IdentityAndOrganizations/Services/PlatformAccess.php) centralizes fresh authorization. Platform mutations serialize on the singleton control row and administrator row; target-agency mutations then lock that agency, sharing its existing lifecycle lock. This deliberately conservative initial lock can reduce throughput. Locking source and SQLite success are not PostgreSQL concurrency certification.

## Proof policy remains gated

Default PIXERA_PLATFORM_IDENTITY_POLICY is empty. No runtime proof policy was approved by this source instruction. The only prepared policy value is verified_email: it requires an active identity, a verified current email and active, unrevoked explicit platform authority.

The bootstrap command does not verify email. Trusted operator provisioning, password establishment and email ownership are distinct. The agency's local unverified-account exception never applies. Operator-only local platform sign-in is not implemented or assumed sufficient. A future owner decision must select an acceptable proof workflow; if existing email-verification source is used, its own schema, proof and SMTP gates must also be satisfied. Do not mark email verified through an ad hoc SQL update.

MFA and production step-up authentication are not implemented. Stronger production controls require separate approved work; this source milestone does not certify production authentication.

## Secure first administrator provisioning

[CreatePlatformAdministrator](../../app/Console/Commands/CreatePlatformAdministrator.php) exposes only:

~~~powershell
php artisan pixera:platform-admin:create
~~~

It requires an interactive terminal and separately enabled provisioning flag. Name/email are requested interactively; password and confirmation use hidden prompts, never command-line options. The existing native password policy requires 12 characters, confirmation and at most 72 bytes; native hashing is reused. Email is trimmed/lowercased according to existing identity conventions.

[ProvisionPlatformAdministrator](../../app/Modules/IdentityAndOrganizations/Services/ProvisionPlatformAdministrator.php) locks the singleton control row, rejects an existing global identity, existing administrator or completed bootstrap, then atomically creates the identity, platform authority, supported permissions, permanent seal and audit event. A failure rolls everything back. Output is generic and excludes input values. Provisioning attribution is trusted_operator_bootstrap, not a claim that the new identity already authenticated.

The seal remains complete even if the original administrator is later inactive/revoked. Re-running the command never becomes an additional-admin or last-admin recovery backdoor.

Additional administrator creation, authority grants/revocations and deletion APIs/commands are deliberately absent: their approver/successor/recovery model has not been approved. This prevents application-driven removal of the final administrator in the current surface. PlatformAccess provides the locked/fresh-authority boundary for a later reviewed lifecycle implementation. No claim is made that arbitrary direct SQL changes are prevented or that a concurrent administrator-revocation workflow has been implemented/tested. Future authority mutation must preserve the final eligible administrator, retain history and use the same lock; separately approved PostgreSQL race tests are required before exposing it.

## Implemented capability catalog

All twelve capabilities have concrete enforcement; no wildcard or future permission inheritance exists:

| Capability | Implemented authority |
| --- | --- |
| platform.dashboard.view | Bounded counts and recent registrations |
| platform.agencies.view | Search/list/detail and role summaries |
| platform.agencies.update | Allowlisted profile fields |
| platform.agencies.suspend | Reasoned, audited suspension |
| platform.agencies.reactivate | Reasoned, audited reactivation |
| platform.memberships.view | Explicit target-agency membership summaries |
| platform.memberships.update | Agency display name/contact changes |
| platform.memberships.status | Eligible membership activation/deactivation |
| platform.memberships.roles | Assign active target-agency roles |
| platform.audit.view | Platform history and safe target-agency activity |
| platform.settings.view | Five non-secret settings |
| platform.settings.update | Validated bounded settings changes |

The first administrator receives this implemented set only. Agency permissions and customizable roles cannot grant any platform capability. Default User serialization and ordinary agency resources expose no platform authority attributes.

## Agency and membership operations

The domain [PlatformDirectory contract](../../app/Modules/IdentityAndOrganizations/Contracts/PlatformDirectory.php) and [Eloquent implementation](../../app/Modules/IdentityAndOrganizations/Repositories/EloquentPlatformDirectory.php) provide dedicated authorized cross-agency queries. No tenant scope or middleware is globally disabled. Search is bound, literal wildcard characters are escaped, UUID equality is used only for valid UUIDs, sort columns/direction are allowlisted and pagination is bounded with deterministic tie-breaking.

Profiles expose approved agency/contact/regional fields, counts and role summaries. Private logo storage paths, credentials and user security fields are excluded. Private media access is not added. Audit summaries require platform.audit.view even within an otherwise-authorized agency detail page; global identity recovery/verification history is excluded.

Suspension/reactivation requires a validated reason and stores actual actor, prior/new status, target agency and time. It preserves user/member/role records. Fresh agency-context checks deny suspended agency operations and clear stale context. Reactivation does not restore separately suspended memberships, activate pending employees or select a tenant. No agency deletion or impersonation exists.

[ManageEmployees](../../app/Modules/IdentityAndOrganizations/Actions/ManageEmployees.php) now shares its actual update/status core across the existing member-authorized entry points and the new explicitly platform-authorized entry point; a fake MemberContext is never created. Platform mutations require a matching X-Pixera-Platform-Agency header, immutable path target, current capability and active target agency. Roles must belong to that agency and be active. Pending identities still require approved activation. Pending membership deactivation still revokes outstanding invitations. The existing last-eligible-agency-administrator invariant runs before commit, including role changes. Unrelated global identity fields, credentials and memberships remain unchanged.

Platform defaults are proposed implementation defaults: Pixera, UTC and INR, with nullable support contacts. Updates are transactional/audited; arbitrary keys, secrets, security flags, environment files and Laravel configuration are rejected. Default timezone/currency apply only to future registrations when platform runtime is enabled. Existing agency preferences are not rewritten. Currency preference does not implement conversion or financial calculations.

## API inventory and browser routes

All API routes below are under /api/v1/platform and remain unregistered in the current runtime.

| Method | Path | Boundary |
| --- | --- | --- |
| POST | /auth/session | Validated credentials, explicit proof eligibility, throttling, CSRF |
| DELETE | /auth/session | Native authenticated platform session, safe invalidation |
| GET | /me | Fresh platform context and capability list |
| GET | /dashboard | platform.dashboard.view |
| GET | /agencies | platform.agencies.view |
| GET | /agencies/{agency} | platform.agencies.view |
| PATCH | /agencies/{agency} | platform.agencies.update plus matching target header |
| POST | /agencies/{agency}/suspend | platform.agencies.suspend plus reason/target |
| POST | /agencies/{agency}/reactivate | platform.agencies.reactivate plus reason/target |
| GET | /agencies/{agency}/memberships | platform.memberships.view |
| GET | /agencies/{agency}/memberships/{membership} | platform.memberships.view, scoped lookup |
| PATCH | /agencies/{agency}/memberships/{membership} | platform.memberships.update; roles additionally require platform.memberships.roles |
| POST | /agencies/{agency}/memberships/{membership}/activate | platform.memberships.status, lifecycle invariant |
| POST | /agencies/{agency}/memberships/{membership}/deactivate | platform.memberships.status, lifecycle invariant |
| GET | /audit-events | platform.audit.view; event/actor/agency/date filters |
| GET | /settings | platform.settings.view |
| PATCH | /settings | platform.settings.update |

Protected APIs use native Sanctum authentication, password-hash session revalidation, explicit platform context and per-operation capability enforcement. Mutation endpoints retain CSRF protection, reject extra fields and sanitize errors through the existing API exception boundary. me has no operation capability requirement beyond current explicit platform authority. Logout permits a previously valid platform context to invalidate its session without requiring dashboard permission.

Prepared browser routes: /platform/login, /platform/dashboard, /platform/agencies, /platform/agencies/{agency}, /platform/audit and /platform/settings. Only the stateless login shell is available now; other browser routes remain unregistered while disabled.

[PlatformApp](../../resources/js/features/platform/PlatformApp.vue) is mounted only for platform paths; ordinary agency routing is preserved. It uses shared monochrome branding, cards, inputs/password visibility, buttons and the existing first-party CSRF transport. Platform navigation is separate. Metrics/activity come only from successful authorized responses; there are no billing, subscription, revenue or growth placeholders.

The [console composable](../../resources/js/features/platform/usePlatformConsole.js) clears protected data on logout/expiry and uses request generations/immutable target checks to reject stale reads and mutations. Forms retain server validation errors, block duplicate submissions, confirm status operations with a reason and never persist credentials in browser storage. Settings/profile forms support reset and unsaved-change warnings. Responsive sidebar/tables reuse existing styles; actual mobile/keyboard/visual acceptance remains deferred, not claimed passed.

## Metrics and audit definitions

Global users counts distinct rows in users, including pending and provisioned identities. Memberships counts agency relationships, not unique people. Active memberships counts status=active, not a claim of effective access to an active agency; agency status, user status, onboarding and permission eligibility still govern access. Pending employees counts onboarding_status=pending_activation. Agency active/suspended counts use current agency status. Recent registrations are ordered by created_at then unique ID.

Platform audit events record provisioned authority, successful login, logout, profile/status/membership/settings mutations. They include explicit authority context and identifiers, safe field names/statuses/reasons and timestamp. Passwords, hashes, session IDs, link tokens, SMTP settings and private paths are excluded. No editing/deletion endpoint exists; cryptographic immutability is not claimed. Historical tenant events remain tenant attributed and are only summarized through the explicit audit capability.

## Verification and remaining gates

All local command results are appended below after execution. Both test profiles force platform runtime/provisioning off and the policy empty in server/env namespaces. New database tests opt in only with the existing uncached testing/in-memory-SQLite guard; no RefreshDatabase is global.

Guarded [PostgreSQL platform tests](../../tests/Feature/Postgres/PlatformPersistenceTest.php) are source only, require the dedicated runner plus process-only write approval and pre-applied reviewed schema. They cover unique/FK/permission constraints, bootstrap atomic rollback and an independent connection contending for the singleton lock. This is not a full concurrent workflow certification. Full bootstrap, agency status/member mutation races, last-admin contention and any future authority-revocation races remain required guarded verification before affected integration. No PostgreSQL test was executed.

PHPStan configuration persistence remains deferred; no recovery, level reduction, suppression or analyzer bypass occurred. Original URS shared-copy comparison, applicable integration/release gates, hosted CI and independent source review remain separate.

## Future activation sequence — NOT EXECUTED

1. Obtain Antigravity's independent source/security review and resolve any confirmed defects.
2. Obtain explicit platform identity-proof approval. Provisioning alone does not satisfy verified_email. Any use of gated verification source requires its own approved schema/proof/provider/sending execution.
3. Reverify the exact database target, privileges/TLS and uncached effective configuration privately. The existing known local privileged/non-TLS connection was not changed or certified for production.
4. Obtain separate operational backup/migration/provisioning/activation authorization and prepare private recovery instructions.
5. Review all pending migrations; do not implicitly include the still-unapproved identity lifecycle migration.
6. Apply only the reviewed platform migration after approval:
~~~powershell
php artisan migrate --database=pgsql --path=database/migrations/2026_12_03_172334_create_platform_administration_tables.php --no-interaction
~~~
7. Enable only PIXERA_PLATFORM_PROVISIONING_ENABLED=true privately under that separate approval, then run the interactive command:
~~~powershell
php artisan pixera:platform-admin:create
~~~
Enter credentials locally using the hidden prompts; never place passwords in shell commands or chat. Disable the provisioning flag afterward. Do not run migrations/seeders to create default administrator credentials.
8. Verify the bootstrap seal, explicit authority/permission assignments and independently approved email ownership/eligibility. If proof is unavailable, stop; do not bypass it.
9. Under separate authorization, select the approved supported policy and enable PIXERA_PLATFORM_ENABLED=true. Default policy remains empty now; verified_email is the only implemented value. Rebuild/refresh reviewed configuration by the established deployment process. Do not enable lifecycle/SMTP/PG test flags as a side effect.
10. Perform the deferred browser checklist and separately approved guarded PostgreSQL verification. Keep PGSQL_TEST_APPROVED=no until its established approval process actually passes.

No live command from this sequence was executed. Never use migrate:fresh, db:wipe, destructive seeding, automatic rollback or a temporary production bypass.

## Deferred acceptance and independent review

Later manual acceptance: stateless gated login; hidden bootstrap; proof eligibility; platform login/logout/session refresh; real metrics; agency search/filter/page/detail; safe profile edits; reasoned suspend/reactivate and stale-tenant rejection; unrelated agency preservation; scoped memberships/roles and pending/last-admin errors; audit attribution/filtering; settings and future-only defaults; ordinary-user/platform context isolation; mobile overflow, keyboard focus, errors and monochrome consistency.

Antigravity should review the exact task diff, bootstrap sealing under contention, purpose of each capability, global User immutability, trusted operator attribution, password/CSRF/session lifecycle, mixed-context rejection, target header/path consistency, current authorization on every repository/mutation, last-admin/activation invariant reuse, safe audit visibility, setting allowlists, guarded migration dependencies, frontend stale-request handling and disabled boot compatibility. Re-run local tests/build; do not perform live operations without the separate authorization.

Additional platform-admin provisioning/revocation/recovery, impersonation, global user management, private media/biometrics, billing/subscriptions and unrelated business modules are excluded or gated. This milestone does not finish all Phase 1 work or grant integration/release acceptance.

## Executed local quality evidence — 2026-12-03

| Check/command | Actual result | Exit code |
| --- | --- | --- |
| PHP syntax on task-created/modified non-Blade PHP | Passed | 0 |
| php vendor/bin/pest tests/Feature/Modules/IdentityAndOrganizations/PlatformAdministrationTest.php tests/Feature/Modules/IdentityAndOrganizations/PlatformReadinessTest.php --configuration=phpunit.xml --compact | 36 passed, 152 assertions | 0 |
| php vendor/bin/pest --configuration=phpunit.xml --compact | 440 passed, 1,429 assertions | 0 |
| php vendor/bin/pint --test | Passed after targeted formatting | 0 |
| node --test tests/Frontend/*.test.js | 71 passed, zero failures | 0 |
| npm run build | Passed; 48 modules transformed; manifest/assets generated | 0 |
| composer validate --strict | Valid | 0 |
| composer check-platform-reqs | Passed, PHP 8.5.13 | 0 |
| composer audit --locked --no-interaction | Zero known advisories | 0 |
| Isolated route:list --path=api/v1/platform --json | 17 prepared operations, no live activation | 0 |
| git diff --check | Passed | 0 |

The executed full suite increases from the prior 404/1,277 baseline to 440/1,429; frontend tests increase from 59 to 71. The existing agency/lifecycle suites remain included and passing. Focused rollback tests use synthetic database-event failures, not weakened production audit behavior. One initial stale-context test incorrectly retained the previous operator password-hash marker while changing actingAs; it was corrected to use actual agency reauthentication. Change-impact review additionally found and fixed agency restoration of platform identity; a dual-authority regression now proves explicit reauthentication and selection.

Pint initially required a second targeted formatting pass; the final check passes. An ineffective dynamic import was replaced with the already-shared static import; the final production build succeeds. PHPStan remains unexecuted/deferred as instructed. PostgreSQL tests, live administrator provisioning, platform login in Herd, SMTP/proof verification, hosted CI and browser/visual/mobile acceptance remain unexecuted or deferred, not passed.

## Task file inventory

The lists below compare against the captured task-entry snapshot, including the previous uncommitted lifecycle work. They are not a claim that all changes relative to HEAD belong to this task.

21 existing files modified; 29 files created.

### Modified

- [.env.example](../../.env.example)
- [app/Modules/IdentityAndOrganizations/Actions/ManageEmployees.php](../../app/Modules/IdentityAndOrganizations/Actions/ManageEmployees.php)
- [app/Modules/IdentityAndOrganizations/Actions/RegisterAgency.php](../../app/Modules/IdentityAndOrganizations/Actions/RegisterAgency.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/IdentityController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/IdentityController.php)
- [app/Modules/IdentityAndOrganizations/Providers/IdentityServiceProvider.php](../../app/Modules/IdentityAndOrganizations/Providers/IdentityServiceProvider.php)
- [app/Modules/IdentityAndOrganizations/Services/MemberSessions.php](../../app/Modules/IdentityAndOrganizations/Services/MemberSessions.php)
- [app/Modules/IdentityAndOrganizations/Services/RequestMemberContext.php](../../app/Modules/IdentityAndOrganizations/Services/RequestMemberContext.php)
- [docs/development/foundation-approval.md](../../docs/development/foundation-approval.md)
- [docs/development/phase-1-implementation-plan.md](../../docs/development/phase-1-implementation-plan.md)
- [docs/development/phase-1-readiness-checklist.md](../../docs/development/phase-1-readiness-checklist.md)
- [docs/development/quality-gates.md](../../docs/development/quality-gates.md)
- [docs/requirements/decision-register.md](../../docs/requirements/decision-register.md)
- [docs/testing/testing-strategy.md](../../docs/testing/testing-strategy.md)
- [phpunit.pgsql.xml](../../phpunit.pgsql.xml)
- [phpunit.xml](../../phpunit.xml)
- [resources/js/app.js](../../resources/js/app.js)
- [resources/js/services/identityApi.js](../../resources/js/services/identityApi.js)
- [resources/views/app.blade.php](../../resources/views/app.blade.php)
- [routes/api.php](../../routes/api.php)
- [routes/web.php](../../routes/web.php)
- [tests/Feature/ExampleTest.php](../../tests/Feature/ExampleTest.php)

### Created

- [app/Console/Commands/CreatePlatformAdministrator.php](../../app/Console/Commands/CreatePlatformAdministrator.php)
- [app/Modules/IdentityAndOrganizations/Contracts/PlatformDirectory.php](../../app/Modules/IdentityAndOrganizations/Contracts/PlatformDirectory.php)
- [app/Modules/IdentityAndOrganizations/DTOs/PlatformContext.php](../../app/Modules/IdentityAndOrganizations/DTOs/PlatformContext.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/PlatformAgencyController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/PlatformAgencyController.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/PlatformOverviewController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/PlatformOverviewController.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/PlatformSessionController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/PlatformSessionController.php)
- [app/Modules/IdentityAndOrganizations/Http/Middleware/RequirePlatformContext.php](../../app/Modules/IdentityAndOrganizations/Http/Middleware/RequirePlatformContext.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/PlatformRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/PlatformRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Resources/PlatformAgencyResource.php](../../app/Modules/IdentityAndOrganizations/Http/Resources/PlatformAgencyResource.php)
- [app/Modules/IdentityAndOrganizations/Models/PlatformAdministrator.php](../../app/Modules/IdentityAndOrganizations/Models/PlatformAdministrator.php)
- [app/Modules/IdentityAndOrganizations/Repositories/EloquentPlatformDirectory.php](../../app/Modules/IdentityAndOrganizations/Repositories/EloquentPlatformDirectory.php)
- [app/Modules/IdentityAndOrganizations/Routes/platform.php](../../app/Modules/IdentityAndOrganizations/Routes/platform.php)
- [app/Modules/IdentityAndOrganizations/Services/PlatformAccess.php](../../app/Modules/IdentityAndOrganizations/Services/PlatformAccess.php)
- [app/Modules/IdentityAndOrganizations/Services/PlatformAdministration.php](../../app/Modules/IdentityAndOrganizations/Services/PlatformAdministration.php)
- [app/Modules/IdentityAndOrganizations/Services/PlatformAudit.php](../../app/Modules/IdentityAndOrganizations/Services/PlatformAudit.php)
- [app/Modules/IdentityAndOrganizations/Services/PlatformPermissionCatalog.php](../../app/Modules/IdentityAndOrganizations/Services/PlatformPermissionCatalog.php)
- [app/Modules/IdentityAndOrganizations/Services/PlatformSessions.php](../../app/Modules/IdentityAndOrganizations/Services/PlatformSessions.php)
- [app/Modules/IdentityAndOrganizations/Services/ProvisionPlatformAdministrator.php](../../app/Modules/IdentityAndOrganizations/Services/ProvisionPlatformAdministrator.php)
- [config/platform.php](../../config/platform.php)
- [database/migrations/2026_12_03_172334_create_platform_administration_tables.php](../../database/migrations/2026_12_03_172334_create_platform_administration_tables.php)
- [docs/development/platform-administration.md](../../docs/development/platform-administration.md)
- [resources/js/features/platform/PlatformApp.vue](../../resources/js/features/platform/PlatformApp.vue)
- [resources/js/features/platform/PlatformLoginPage.vue](../../resources/js/features/platform/PlatformLoginPage.vue)
- [resources/js/features/platform/platformApi.js](../../resources/js/features/platform/platformApi.js)
- [resources/js/features/platform/usePlatformConsole.js](../../resources/js/features/platform/usePlatformConsole.js)
- [tests/Feature/Modules/IdentityAndOrganizations/PlatformAdministrationTest.php](../../tests/Feature/Modules/IdentityAndOrganizations/PlatformAdministrationTest.php)
- [tests/Feature/Modules/IdentityAndOrganizations/PlatformReadinessTest.php](../../tests/Feature/Modules/IdentityAndOrganizations/PlatformReadinessTest.php)
- [tests/Feature/Postgres/PlatformPersistenceTest.php](../../tests/Feature/Postgres/PlatformPersistenceTest.php)
- [tests/Frontend/platform.test.js](../../tests/Frontend/platform.test.js)

## Final preservation and documentation checks

Task-entry comparison found 21 modified existing files and 29 new files, no missing files and 284 unchanged baseline files. Private .env/testing profiles, Composer/npm manifests and lockfiles, User identity model, original requirements/ADRs and PostgreSQL guard implementation remain unchanged. All 200 internal links and 31 referenced anchors in task-modified/new documentation resolve; all 50 task text files pass whitespace checks. The new source and shared-code diff were reviewed. Branch remains richa at 11f0eda; nothing is staged, committed, pushed or merged. No source archive was regenerated. Build output is ignored. Manual/hosted/production acceptance and independent review remain pending.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
