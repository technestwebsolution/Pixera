# Database-per-tenant implementation and local verification

Verified 2026-12-08 on `richa`, HEAD `e1d3e2865781dbc696344c6ade8bdfab6c066f6e`. Source implementation, isolated tests and local activation are complete at this checkpoint. Authenticated existing-module navigation and representative responsive layouts were verified. Populated synthetic Client persistence, Attendance check-in/out and an A → B → A browser switch also passed. Browser acceptance remains open for new-account registration/provisioning progress and gated platform operations. Owner visual acceptance has not been asserted. No full-completion heading is used.

## A. Previous architecture

The effective target was `127.0.0.1:5432/pixera/public`, PostgreSQL 17.12 Homebrew: one shared database, public schema, agency IDs and scoped services, no dynamic tenant database creation. Fifty-one original tables were inspected. The ordinary account had superuser/CREATEDB/CREATEROLE and loopback authentication used trust. Fresh target verification, not earlier counts, governed cutover. Herd's pixera site resolves to this repository.

## B. Implemented architecture

Central default `central` points to the existing physical `pixera` database. Each agency has a dedicated physical database and runtime role. The trusted logical tenant registry is central. Authentication, membership and permissions stay authoritative centrally; business reads/writes resolve an explicit scoped tenant connection. Scope clears before/after requests/jobs, including exceptions. There is no enabled-tenancy fallback to shared business records. Laravel's modular monolith, Vue routes and reusable UI remain.

## C. Ownership

[Complete 51-table inventory](tenant-table-ownership.md): 24 original central tables, 26 original tenant business tables, one mixed historical audit table. Central now has two added registry/operation tables; all original business tables remain physically present but inaccessible to the new ordinary account. Each dedicated database has 26 business tables plus tenant identity, migration ledger, business audit facts and outbox. Tenant-local foreign keys remain; central agency/user/membership references are revalidated through central services and import/restore verification.

Payments/Receipts, Tasks, Cash Book, Galleries, Partners and future AI tables have not been scaffolded. They must be tenant-owned when implemented.

## D. Registry

`tenant_databases` stores immutable logical agency/tenant identity, generated physical database name, approved placement, encrypted-secret reference, state, schema, generation, health and operational timestamps. `tenant_provisioning_operations` stores durable attempts/lease/failure state. Safe status APIs omit database/role/secret/connection information. See [source](../../database/migrations/2026_12_08_063015_create_tenant_database_registry.php) and [resolution](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantContext.php).

## E. Automatic provisioning

Registration commits central identity, memberships, role assignments, registry and durable operation before queue publication. Restricted worker reserves opaque resources, applies schema, initializes settings/marker, verifies permissions and marks ready. Advisory locks and lease/ownership comments make duplication safe; collisions are never dropped/adopted blindly. Queue publication failure retains pending state and is tested.

Two new synthetic agencies registered through the real registration action and were automatically provisioned by the supervised local worker, without direct provisioning calls in their verification. Same-label Client/Lead/Quotation/Event/Attendance records persisted independently; one synthetic global identity switched between both. No synthetic business record was created in the owner's agency. The synthetic agencies and their private evidence are retained separately.

## F. Credential security

New central runtime, migration, provisioning, backup and per-physical-tenant roles are separate. Ordinary central and tenant accounts have superuser=false, CREATEDB=false, CREATEROLE=false, schema CREATE=false and TEMP=false. The central runtime also cannot access legacy business tables. Tenant A credentials were denied access to B and central on the active local server; isolated tests additionally execute denied DDL/database/role creation. Wrong-password rejection was verified after scoped SCRAM activation.

A Pixera-runtime-only reject rule also blocks unrelated database connections, even when the disposable test deliberately grants CONNECT. All four active ordinary runtime roles were denied postgres on the active server; the central runtime reconnected to pixera successfully. Original unrelated database privileges were not changed.

A Pixera-only managed SCRAM prefix was prepended to the original HBA, leaving unrelated original rules unchanged; parser errors=0. PUBLIC privileges were revoked only for Pixera target databases/schema as reviewed. Original recovery account/password remain unchanged and usable through the preserved administrator connection path. No existing user password or APP_KEY changed. Local secrets are encrypted owner-only files; same-OS-user separation is not a production secret boundary.

## G. Existing modules

Settings business models/services, CRM repositories/writes, Finance quotations/templates/documents, Bookings/Events and Workforce persistence resolve tenants. Central employee/membership/role directory lookups are batched rather than cross-database SQL joins. Existing money calculations, immutable quotation revisions, sequence/idempotency constraints, agency/revision checks, private document policies and feature gates remain.

Actual verification discovered and corrected: canonical macOS private PDF paths without sandbox widening; personal Notifications navigation clearing local Vue identity; the platform retry agency-header mismatch; Attendance using unavailable randomUUID on HTTP. Attendance now uses the shared secure request-ID helper with retry identity preserved and a meaningful regression test. Regression tests cover each. Browser URLs/payloads remain; safe status fields and the required business-write generation header are additive contract changes.

## H. Existing agency transfer

One existing agency moved into its dedicated database. Source business rows, including an actual Client, Lead, follow-up and draft quotation, were copied with original UUIDs, revisions, numbers, timestamps and relationships. No original shared row/table was deleted. Canonical row hashes/counts and central references matched before cutover.

Transferred nonempty table counts:

| Table | Rows |
| --- | ---: |
| `agency_settings` | 1 |
| `agency_master_items` | 2 |
| `crm_clients` | 1 |
| `crm_client_activities` | 1 |
| `crm_leads` | 1 |
| `crm_lead_activities` | 2 |
| `crm_lead_follow_ups` | 1 |
| `finance_quotations` | 1 |
| `finance_quote_events` | 2 |
| `finance_quote_sequences` | 1 |
| `tenant_business_audit_events` | 8 |

## I. Preservation

Fresh backup restored all 51 original tables and 49 media files in a different PostgreSQL cluster. After activation and synthetic registration, a separate read-only comparison checked every original row by primary key against that rehearsal: **165 original rows across 45 tables preserved**, 49 original media hashes matched and APP_KEY hash unchanged. Six mutable infrastructure/migration tables are explicitly outside unchanged-row claims: migrations, sessions, cache, cache_locks, jobs, failed_jobs. Central authoritative identities/memberships/roles and original business rows were included. New synthetic rows are additional, not substitutions.

## J. Migration evidence

Only new central migration `2026_12_08_063015_create_tenant_database_registry.php` was applied live. Historical root migrations were not replayed. Each of the three active tenants has its own `tenant_migrations` ledger version 1, schema version 1, generation 1 and ready state. Reviewed tenant schema preserves 21 internal foreign keys and adds agency ownership checks. The migration command backs up first, supports canary/bounded batches, and isolates failures. See [migration operations](tenant-database-migrations.md).

## K. Multi-agency isolation

Sanitized active database metadata:

| Purpose | Physical database | State/schema/generation |
| --- | --- | --- |
| Existing agency | `pixera_tenant_898e1e7ba1da402a85726d544d3423b1` | ready / 1 / 1 |
| Synthetic A | `pixera_tenant_ce9473350b93410ab447abcd9a3c4047` | ready / 1 / 1 |
| Synthetic B | `pixera_tenant_af1563667d0a4e649b2d8c89960372a4` | ready / 1 / 1 |

Credential restrictions are verified on actual PostgreSQL, not only mocks. A/B cross-identifiers, document access, stale browser generation, central authority/revocation, wrong marker/schema/status, worker exception cleanup and generation cache isolation are covered in the disposable-cluster suite. A restored physical database used only for live recovery rehearsal remains unmapped and retained for review; active mappings are the three above.

## L. Queues and cache

Sessions, queues, failures, cache and locks use central explicitly. The dedicated local LaunchAgent is `ai.pixera.tenant-provisioning.e5dd7f7b`; its private operator metadata references encrypted secrets, and the worker processes only `tenant-provisioning` plus bounded pending/expired-lease recovery. Queue retry_after=700 exceeds worker timeout=600. Default business/mail workers receive no provisioning process flag/references. Future tenant jobs require fresh actor/generation resolution and finally cleanup. Tenant cache namespaces include agency plus recovery generation; no unrelated cache flush was performed.

The local LaunchAgent runs in this user's GUI domain and restarts automatically there. It is not a system/production service and is unavailable before that user logs in. See [provisioning](tenant-provisioning.md) for command/retry limitations.

## M. Backup and recovery

Fresh pre-cutover backup, checksums, actual restoration and migration rehearsal passed. Existing-agency independent pg_dump/media-manifest backup and restore into a NEW unmapped physical database passed live. Isolated tests activated an A restore, preserved B and rejected stale jobs/cache/writes. A restore after newer business writes is explicitly rejected. Old databases remain; no active database was overwritten or dropped. Atomic private journals identify reserved/rehearsed/fenced/failed recovery resources.

A postactivation central registry/configuration and seven-file encrypted-vault snapshot was also captured with hashes, using the read-only backup role. Production encryption/retention/PITR/remote replication are not implemented. Missing/changed active media requires reviewed recovery; the local restore command never overwrites it automatically. See [recovery](tenant-backup-recovery.md).

Private backup location (not a public URL):

`/Users/etenapplestores/Library/Application Support/Pixera/Backups/tenancy-20261208-095027-cae610`

Private manifests, source/import fingerprints, runtime role checks, synthetic evidence, operation journals and configuration snapshots are retained there. Do not publish them or copy credentials into a report.

## N. Platform operations

Existing platform directory/details expose safe tenant status/schema/generation/last verification/backup and sanitized failure. Retry requires current platform authority, `platform.agencies.update`, the established platform agency header, a reason, failed status and no active lease. It resets bounded attempts, audits prior attempts/reason and enqueues after commit; missing permission and incorrect header are tested. Platform access does not imply tenant business browsing.

Local platform runtime remains disabled under its existing independent policy. No platform identity was created, no existing role was upgraded and no platform flag was enabled. Actual authenticated platform browser acceptance is consequently pending that existing gate; isolated endpoint tests pass.

## O. Source inventory

This task adds the tenancy service boundary below and refactors existing public services/repositories rather than duplicating identities or rebuilding modules. Existing Events/Bookings and other prior working-tree changes remain. The complete tree is intentionally unstaged. Concurrent external frontend work added a public homepage, changed the app bootstrap and shared styling, and added five tests during this task; those changes were preserved and are included in the final current-tree build/test totals. They are not attributed to the tenancy implementation.

### Tenancy services

- [PixeraAuthenticationRules.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/PixeraAuthenticationRules.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/PixeraAuthenticationRules.php`.
- [TableOwnership.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TableOwnership.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TableOwnership.php`.
- [TenantBackupRecovery.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantBackupRecovery.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantBackupRecovery.php`.
- [TenantBusinessAudit.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantBusinessAudit.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantBusinessAudit.php`.
- [TenantContext.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantContext.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantContext.php`.
- [TenantDataVerification.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantDataVerification.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantDataVerification.php`.
- [TenantDatabase.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantDatabase.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantDatabase.php`.
- [TenantJobScope.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantJobScope.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantJobScope.php`.
- [TenantLegacyImport.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantLegacyImport.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantLegacyImport.php`.
- [TenantMigrations.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantMigrations.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantMigrations.php`.
- [TenantProvisioning.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantProvisioning.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantProvisioning.php`.
- [TenantSecrets.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantSecrets.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantSecrets.php`.
- [TenantStatus.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantStatus.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantStatus.php`.
- [UsesTenantConnection.php](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/UsesTenantConnection.php) — `app/Modules/IdentityAndOrganizations/Services/Tenancy/UsesTenantConnection.php`.

### Operational commands

- [BackupTenantDatabase.php](../../app/Console/Commands/BackupTenantDatabase.php) — `app/Console/Commands/BackupTenantDatabase.php`.
- [ImportLegacyTenantData.php](../../app/Console/Commands/ImportLegacyTenantData.php) — `app/Console/Commands/ImportLegacyTenantData.php`.
- [MigrateTenantDatabases.php](../../app/Console/Commands/MigrateTenantDatabases.php) — `app/Console/Commands/MigrateTenantDatabases.php`.
- [ProvisionTenantDatabases.php](../../app/Console/Commands/ProvisionTenantDatabases.php) — `app/Console/Commands/ProvisionTenantDatabases.php`.
- [PublishTenantAudit.php](../../app/Console/Commands/PublishTenantAudit.php) — `app/Console/Commands/PublishTenantAudit.php`.
- [RestoreTenantDatabase.php](../../app/Console/Commands/RestoreTenantDatabase.php) — `app/Console/Commands/RestoreTenantDatabase.php`.
- [WorkTenantProvisioning.php](../../app/Console/Commands/WorkTenantProvisioning.php) — `app/Console/Commands/WorkTenantProvisioning.php`.

### Infrastructure and tests

- [tenancy.php](../../config/tenancy.php) — `config/tenancy.php`.
- [database.php](../../config/database.php) — `config/database.php`.
- [ProvisionTenantDatabase.php](../../app/Jobs/ProvisionTenantDatabase.php) — `app/Jobs/ProvisionTenantDatabase.php`.
- [TenantRequestLifecycle.php](../../app/Http/Middleware/TenantRequestLifecycle.php) — `app/Http/Middleware/TenantRequestLifecycle.php`.
- [TenantOperationsController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/TenantOperationsController.php) — `app/Modules/IdentityAndOrganizations/Http/Controllers/TenantOperationsController.php`.
- [2026_12_08_063015_create_tenant_database_registry.php](../../database/migrations/2026_12_08_063015_create_tenant_database_registry.php) — `database/migrations/2026_12_08_063015_create_tenant_database_registry.php`.
- [0001_business_schema.php](../../database/tenant-migrations/0001_business_schema.php) — `database/tenant-migrations/0001_business_schema.php`.
- [tenant-operations.php](../../scripts/tenant-operations.php) — `scripts/tenant-operations.php`.
- [test-tenant-postgres.php](../../scripts/test-tenant-postgres.php) — `scripts/test-tenant-postgres.php`.
- [phpunit.tenancy.xml](../../phpunit.tenancy.xml) — `phpunit.tenancy.xml`.
- [phpunit.xml](../../phpunit.xml) — `phpunit.xml`.
- [TestCase.php](../../tests/TestCase.php) — `tests/TestCase.php`.
- [TenancyPostgresEnvironment.php](../../tests/Support/TenancyPostgresEnvironment.php) — `tests/Support/TenancyPostgresEnvironment.php`.
- [TenancyGuardedPostgresConnector.php](../../tests/Support/TenancyGuardedPostgresConnector.php) — `tests/Support/TenancyGuardedPostgresConnector.php`.
- [tenancy-concurrent-worker.php](../../tests/Support/tenancy-concurrent-worker.php) — `tests/Support/tenancy-concurrent-worker.php`.
- [TenantDatabaseIsolationTest.php](../../tests/Feature/TenancyPostgres/TenantDatabaseIsolationTest.php) — `tests/Feature/TenancyPostgres/TenantDatabaseIsolationTest.php`.
- [TenantContextTest.php](../../tests/Feature/TenantContextTest.php) — `tests/Feature/TenantContextTest.php`.
- [TenantOwnershipTest.php](../../tests/Feature/TenantOwnershipTest.php) — `tests/Feature/TenantOwnershipTest.php`.
- [tenancy.test.js](../../tests/Frontend/tenancy.test.js) — `tests/Frontend/tenancy.test.js`.

### Vue integration

- [App.vue](../../resources/js/App.vue) — `resources/js/App.vue`.
- [TenantAvailability.vue](../../resources/js/components/layout/TenantAvailability.vue) — `resources/js/components/layout/TenantAvailability.vue`.
- [AgencySelector.vue](../../resources/js/components/auth/AgencySelector.vue) — `resources/js/components/auth/AgencySelector.vue`.
- [PlatformApp.vue](../../resources/js/features/platform/PlatformApp.vue) — `resources/js/features/platform/PlatformApp.vue`.
- [identityApi.js](../../resources/js/services/identityApi.js) — `resources/js/services/identityApi.js`.
- [useIdentitySession.js](../../resources/js/composables/useIdentitySession.js) — `resources/js/composables/useIdentitySession.js`.
- [identitySession.test.js](../../tests/Frontend/identitySession.test.js) — `tests/Frontend/identitySession.test.js`.

Modified module persistence entry points include CRM Client/Lead repositories and writes, Finance QuotationRepository/Access/Writes/Documents/Templates/AcceptedQuoteSnapshot/QuotationPdf, Bookings project/shoot/crew/content/document services and repositories, Workforce records/Attendance/Leave/Holidays/Mutation, and Identity SettingsWrites/AgencyAudit/business Settings models/WorkforceDirectory/LeadDirectory/QuotationBranding. Registration action/controller, request context, workspace/platform repositories/resources, routes, AppServiceProvider and bootstrap middleware wire the boundary. AGENTS, shared workflow, ADRs and module standards link the maintained tenancy docs.

The schema payload is packaged as a normal PHP migration source file because the existing security/export policy correctly excludes SQL dumps. Its returned SQL bytes and every activated tenant ledger checksum remain identical; no applied SQL or live ledger was changed. The exact public `phpunit.tenancy.xml` was added to the existing source-export root allowlist. Private dump exclusions remain intact; PowerShell execution is still unavailable.

Additional frontend files: [shared request IDs](../../resources/js/services/requestKey.js), [focused Attendance mutation](../../resources/js/features/workforce/useAttendanceClock.js), [HTTP/retry regression](../../tests/Frontend/attendanceClock.test.js). The Leads helper export remains compatible.

## P. Automated regression results

| Check | Final result |
| --- | --- |
| Complete isolated Pest | **654 passed, 3,001 assertions**, 23.791 seconds |
| Complete frontend native Node suite | **177 passed**, zero failures, 1.093 seconds (includes concurrently added homepage tests) |
| Production Vite build | PASS, 173 modules; app entry JS 76.18 kB/29.90 kB gzip, CSS 75.66 kB; separate App chunk 38.33 kB |
| PHP syntax | PASS; 344 project PHP files |
| Pint dirty-file formatting | PASS |
| Composer strict validation/platform requirements | PASS |
| Installed/locked agreement | 139/139 packages, exact version/source-reference match |
| Current uncached locked security audit | PASS; zero advisories |
| Whitespace | `git diff --check` PASS |
| Source-security/export PowerShell scripts | NOT RUN; PowerShell unavailable on this macOS environment |
| PHPStan | DEFERRED per owner restriction |

Actual earlier failed runs were resolved, not counted as passes: sandboxed PDF checks could not run until the suite used the approved existing local PDF runtime; a temporary-path alias needed canonicalization; post-cutover test infrastructure inherited central aliases until SQLite bootstrap was strengthened; new test expectations were corrected to installed API contracts. No platform bypass, dependency change or reduced assertions was used.

## Q. PostgreSQL integration and concurrency

**17 passed, 117 assertions**, 10.177 seconds on a freshly initialized separate cluster with synthetic records and SCRAM. Active port 5432 and real-data restoration clusters are excluded by the guard. Real separate PHP workers tested duplicate provisioning, business sequence increments and conflicting confirmed crew assignment. Failed migration isolation/retry, lost queue publication recovery, cache generations and restore protection passed. The legacy `PGSQL_TEST_APPROVED=no` remains; the new test runner uses only its separate process-scoped manifest/approval. See [test architecture](tenant-security-testing.md).

## R. Performance

One synthetic local checkpoint: cold tenant connection 5.31 ms; scoped reuse 0.0088 ms; registration+provisioning 182.25 ms; empty Client API 9.69 ms (9 central + 3 tenant queries, 7.01 ms SQL, 75 bytes); peak PHP memory 54.5 MiB. Dashboard 25.27 ms (13 central/0 tenant); Event calendar 27.03 ms (13 central/3 tenant). A worker drain of accumulated test provisioning jobs took 3,233 ms. These are measured samples, not SLAs. Later disposable runs vary. Browser network request counts could not be obtained through the available DOM-only page API; selected-tab/no-extra-request behavior is covered in frontend tests, not claimed as measured network evidence.

Connection count, server capacity, fleet migration duration and backups grow with tenants. Placement metadata is extensible, but current privileged operations support only local placement. No PgBouncer, production scheduler or HA service was installed. Separate databases do not inherently improve query speed.

## S. Local activation

Completed: fresh target verification; backup/checksum/real-data rehearsal; scoped roles/authentication; one reviewed central migration; original agency provisioning and exact import; restricted credentials/explicit central infrastructure; tenancy flag; worker supervision; production build; preservation/recovery checks. Existing business flags and platform gate remain. APP_KEY and existing passwords are unchanged. Original shared tables stay protected.

Cutover's final child initially inherited its parent's old environment; it was rerun successfully in a fresh process before maintenance was released. The first shell-detached worker did not survive its launcher; the uniquely named LaunchAgent replaced it and actually provisioned both synthetic registrations. A running owner-started Vite dev server advertised IPv6 development assets that left the browser blank on refresh; its generated public/hot marker was privately saved and removed to select the verified production manifest. Development processes were left running. Restarting Vite can recreate that marker; the saved marker is in the private operator backup for review.

## T. Actual authenticated browser evidence

Owner manually signed in and selected the agency at actual Herd `pixera.test`. Verified authenticated Dashboard, Settings → People, all eleven Settings sections, Leads, Clients, Quotations, Events/calendar and all seven Crew/Attendance routes. Crew global entry opened `/crew`, not `/employees`; actual central member row appeared. Existing office-label requirement kept owner check-in disabled while preserved 09:00–19:00 hours displayed. No synthetic browser mutation was made in the owner agency.

Production refresh/direct Crew access and browser back/forward were exercised. Desktop 1440×1000, tablet 834×1112 and mobile 390×844 screenshots were captured for Crew and Settings. Mobile document width=390; Crew calendar viewport=308/scrollable content=1535, so calendar overflow remains inside its region. One Settings heading and the existing vertical white panel were verified. No page redesign was made. Additional actual browser verification used the separate synthetic global identity: both ready agencies appeared, Agency A saved a new Client through its form and retrieved it after refresh, Agency B did not display that A-only record, and switching back restored it. Opening B’s exact Client URL while A was selected displayed “The requested resource is unavailable,” confirming the actual browser denial path. Existing synthetic Leads, Quotations and Events retrieved under the selected agency. Agency B check-in and check-out confirmations both persisted after the HTTP request-ID correction. No owner business record was changed. New-account registration/provisioning-progress requires the final manual credential-entry handoff and remains unverified, as do disabled platform pages and owner visual acceptance. The verified synthetic Agency A session is signed out for the final registration handoff. The browser is prepared at the synthetic registration form; owner entry of new credentials/submission is pending. Existing account passwords are unchanged.

Screenshots (local private artifacts, not public URLs):

- [Crew desktop](../../storage/app/private/tenant-verification-screenshots/crew-desktop.jpg), [tablet](../../storage/app/private/tenant-verification-screenshots/crew-tablet.jpg), [mobile](../../storage/app/private/tenant-verification-screenshots/crew-mobile.jpg).
- [Settings desktop](../../storage/app/private/tenant-verification-screenshots/settings-desktop.jpg), [tablet](../../storage/app/private/tenant-verification-screenshots/settings-tablet.jpg), [mobile](../../storage/app/private/tenant-verification-screenshots/settings-mobile.jpg).
- [Two ready synthetic agencies](../../storage/app/private/tenant-verification-screenshots/synthetic-agency-selection.jpg), [Client A after refresh](../../storage/app/private/tenant-verification-screenshots/synthetic-clients-a.jpg), [Client B isolation](../../storage/app/private/tenant-verification-screenshots/synthetic-clients-b.jpg), [synthetic Event B](../../storage/app/private/tenant-verification-screenshots/synthetic-events-b.jpg), [persisted Attendance B](../../storage/app/private/tenant-verification-screenshots/synthetic-attendance-b.jpg), [actual cross-tenant rejection](../../storage/app/private/tenant-verification-screenshots/synthetic-cross-tenant-denied.jpg).

## U. Manual URLs

The Boost absolute-URL tool was unavailable; URLs below were verified against actual Herd site metadata/browser navigation. Sign-in/selection and permissions remain required.

| Page | URL |
| --- | --- |
| Login | http://pixera.test/login |
| Agency selection | http://pixera.test/agencies |
| Dashboard | http://pixera.test/dashboard |
| Studio | http://pixera.test/settings/studio |
| Plan | http://pixera.test/settings/plan |
| Invite a Studio | http://pixera.test/settings/referrals |
| People | http://pixera.test/settings/people |
| Notifications | http://pixera.test/settings/notifications |
| Watermark | http://pixera.test/settings/watermark |
| Lists | http://pixera.test/settings/lists |
| Google Drive | http://pixera.test/settings/google-drive |
| Excel Import | http://pixera.test/settings/import |
| AI Assistant | http://pixera.test/settings/ai-assistant |
| Activity Log | http://pixera.test/settings/activity-log |
| Leads | http://pixera.test/leads |
| Clients | http://pixera.test/clients |
| Quotations | http://pixera.test/quotations |
| Events/calendar view | http://pixera.test/projects |
| Crew/Big dates | http://pixera.test/crew |
| One day | http://pixera.test/crew/one-day |
| Freelancer requests | http://pixera.test/crew/freelancer-requests |
| Attendance Today | http://pixera.test/crew/attendance |
| Attendance Month | http://pixera.test/crew/attendance/month |
| Leave | http://pixera.test/crew/attendance/leave |
| Holidays | http://pixera.test/crew/attendance/holidays |
| Compatible employee administration | http://pixera.test/employees |
| Platform login (runtime disabled) | http://pixera.test/platform/login |

## V. Documentation

[ADR-006](../architecture/decisions/ADR-006-database-per-tenant.md), [architecture](database-per-tenant-architecture.md), [ownership](tenant-table-ownership.md), [provisioning](tenant-provisioning.md), [migrations](tenant-database-migrations.md), [backup/recovery](tenant-backup-recovery.md), [security testing](tenant-security-testing.md), AGENTS, shared AI workflow, coding standards and existing module records were updated. Historical ADR-004 and prior execution evidence remain.

## W. Remaining gates and limitations

Owner visual acceptance and the remaining authenticated browser scenarios above are pending; the full definition of done is not claimed. Platform runtime remains independently disabled. Production secret manager/OS identity separation, encrypted remote backups/PITR, TLS/HA/pooling, alerting and multi-server operations remain future deployment work. Privileged local provisioning and same-user encrypted file access must not be represented as hardened production service isolation. Recovery over newer writes is refused; post-copy/pre-registry crash reconciliation and missing/changed media require explicit operator review. No broad destructive test approval was enabled.

Original invalid Studio contact-phone data and empty office label were preserved; correction belongs to the owner. Unsupported Drive/import/AI/plans/referrals/freelancer provider/payroll/geofencing/export and Payments remain unavailable. Source-security/export scripts and PHPStan are not certified by the other passing checks.

## X. Readiness for remaining modules

The local dedicated-database foundation is active and covered by real PostgreSQL tests. Future Payments must use the tenant ledger boundary, keep manual method/source separate, stable IDs/idempotency, central trusted provider-to-agency routing and private per-agency gateway references. Razorpay is only a documented future provider; no SDK, credentials, webhook, links, checkout or external transaction was added. Resume another module only after the owner reviews the actual interface and outstanding acceptance gates. No dependency installation/update, staging, commit, push or merge was performed; branch and HEAD remain unchanged.

## Source evidence index

Line numbers refer to this verified working-tree checkpoint.

| Source | Evidence location |
| --- | --- |
| [`config/database.php`](../../config/database.php) | Line 104: `'central' =>` |
| [`config/tenancy.php`](../../config/tenancy.php) | Line 4: `'enabled' =>` |
| [`app/Modules/IdentityAndOrganizations/Actions/RegisterAgency.php`](../../app/Modules/IdentityAndOrganizations/Actions/RegisterAgency.php) | Line 47: `if (config('tenancy.enabled'))` |
| [`app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantProvisioning.php`](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantProvisioning.php) | Line 14: `public function reserve` |
| [`app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantProvisioning.php`](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantProvisioning.php) | Line 115: `public function createResources` |
| [`app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantContext.php`](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantContext.php) | Line 46: `public function connection` |
| [`app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantDatabase.php`](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantDatabase.php) | Line 32: `public static function transaction` |
| [`app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantLegacyImport.php`](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantLegacyImport.php) | Line 13: `public function import` |
| [`app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantBackupRecovery.php`](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantBackupRecovery.php) | Line 212: `public function restore` |
| [`app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantMigrations.php`](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/TenantMigrations.php) | Line 20: `$sql = require` |
| [`app/Modules/IdentityAndOrganizations/Services/Tenancy/PixeraAuthenticationRules.php`](../../app/Modules/IdentityAndOrganizations/Services/Tenancy/PixeraAuthenticationRules.php) | Line 28: `$runtime =` |
| [`app/Http/Middleware/TenantRequestLifecycle.php`](../../app/Http/Middleware/TenantRequestLifecycle.php) | Line 14: `public function handle` |
| [`app/Jobs/ProvisionTenantDatabase.php`](../../app/Jobs/ProvisionTenantDatabase.php) | Line 27: `public function handle` |
| [`app/Modules/IdentityAndOrganizations/Http/Controllers/TenantOperationsController.php`](../../app/Modules/IdentityAndOrganizations/Http/Controllers/TenantOperationsController.php) | Line 17: `public function retry` |
| [`resources/js/services/identityApi.js`](../../resources/js/services/identityApi.js) | Line 11: `tenantGenerations` |
| [`resources/js/features/workforce/useAttendanceClock.js`](../../resources/js/features/workforce/useAttendanceClock.js) | Line 3: `export function useAttendanceClock` |
| [`tests/TestCase.php`](../../tests/TestCase.php) | Line 25: `defined('STORIX_PGSQL_TESTING') === false` |

## Final manual registration handoff

The non-credential fields are prepared for `Pixera isolated registration C e5dd7f7b` / `Synthetic registration administrator`. The owner must enter an example.test email and test password, confirm it and submit. Computer-use rules require manual entry/submission of newly created credentials. This is a UI action requirement, not a request for duplicate database activation approval. Do not post credentials in chat. After the owner returns, verify registration response, automatic database provisioning/status and any existing email-proof gate; do not bypass authentication or mark an existing identity verified.
