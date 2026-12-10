# Pixera Events and Bookings

## Delivery status

Source workflows and isolated regression verification are implemented. **The owner explicitly approved local Events activation on 2026-12-08; backup restoration, scratch rehearsal and local activation are complete.** Actual authenticated browser workflows and owner visual acceptance remain pending. Do not describe visual/operational acceptance as complete until that evidence is recorded.

Work remains on `richa` at starting HEAD `e1d3e2865781dbc696344c6ade8bdfab6c066f6e`. Earlier draft work and all existing modules are preserved. The owner supplied the two Events/listing and creation-drawer references in this chat, and selected **Events** as the visible business terminology. The canonical frontend route is `/events`. Existing `/projects` links redirect with their path and query preserved. Internal `booking_projects`, project UUIDs, permission keys and `/api/v1/projects` remain stable compatibility identifiers.

## Local visibility correction — 2026-12-09

The active checkout at `46dd149` lacked the existing Bookings and database-per-tenant implementation, although the preserved stash contained it and the local databases were already provisioned. Restored the applicable source into the working tree through read-only snapshot extraction and content merging; the branch, commits, index and stash were not changed. Unrelated public-homepage work was excluded. This recovery accounts for the broad cross-module tenant connection changes in the working tree.

Read-only checks verified the local central database and all three ready tenant identity markers, schema version 1, and twelve existing Events permission grants per agency. Bookings and tenancy flags were already true. Restored the `central` connection definition and changed only connection aliases for central/session/queue/cache routing; credentials, APP_KEY and application URLs are unchanged. Cleared configuration cache, rebuilt frontend assets and restarted the previously approved loopback server because its `--no-reload` process retained the earlier connection aliases; authenticated Events verification passed again after restart. No live migration, grant, schema change, backup, restore or business-record write was performed. The owner selected **Keep live records unchanged** for browser verification.

`/events` is canonical across navigation, Dashboard, Clients, Leads, Quotations, Crew and calendar links; authenticated legacy `/projects` links redirect without changing the established `/api/v1/projects` contract or internal table/model/permission identifiers. The terminology audit retains generic software-project wording, historical source evidence and compatibility identifiers. User-facing Event permission descriptions already use Events.

Dashboard onboarding, both Add Shoot actions, Calendar, Add Client, selected-period shoot counts, all-time Clients and today's schedule now use existing authorized workflows and tenant APIs. UI-only `new=1` is consumed by Clients without forwarding it to the strict API. Failed reads stay unavailable rather than becoming zero; financial metrics remain gated. Summary requests are independent and cancel stale tenant responses. The PostgreSQL regression measures exactly two tenant booking queries for the shoot count and today's schedule; period changes do not refetch Clients.

Verification: 779 isolated backend tests, 18 disposable PostgreSQL regressions (146 assertions), 199 frontend tests, PHPStan with zero errors, Pint and production build. PostgreSQL tests use a separate random-port disposable cluster, never the active local server. Existing synthetic tests cover Event creation/editing, multiple shoots, calendar intervals, crew conflict checks, client and accepted-quotation linking, deliverables, private documents, notes and tenant isolation. No real OAuth, synchronization, biometric provider or outgoing communication was invoked.

The actual authenticated in-app browser verified Events navigation/active state, direct access and refresh, legacy calendar redirect with query preservation, listing/calendar empty states, Dashboard counts (0 shoots, 1 client), shoot onboarding/quick actions and Add Client drawer. Checked desktop 1440×900, tablet 820×1180 and mobile 390×844. The New Event form displayed two unsaved shoots, client choices, crew requirements and a deliverable. All forms were cancelled. The selected real studio has no Events; persisted create/edit, assignments, document/notes writes and quotation conversion are therefore automated-test evidence, not claimed as live-browser write verification. Owner visual acceptance remains separate.

Fresh screenshots are saved in the chat's local visualization directory as `events-dashboard-desktop.jpg`, `events-list-desktop.jpg`, `events-calendar-desktop.jpg`, `events-dashboard-tablet.jpg`, `events-calendar-tablet.jpg`, `events-dashboard-mobile.jpg`, `events-calendar-mobile.jpg`, `events-dashboard-add-client-mobile.jpg` and `events-multiple-shoots-mobile.jpg`. Browser console inspection after the corrected build returned no errors. Earlier delivery/activation evidence below remains historical.

## Domain and persistence

Bookings owns one engagement (`booking_projects`) and its scheduled shoots (`booking_events`). Crew assignments and requirements belong to shoots. Deliverables, private documents and notes belong to the engagement; a deliverable may reference one of its shoots. Composite foreign keys enforce agency/parent relationships. Identity, Clients, Leads and Finance continue to own their authoritative records; no new client or employee identity system is introduced.

Pending additive migrations, in this exact order:

1. `2026_12_07_160753_create_booking_project_tables.php`: sequences, engagements, shoots, requirements, assignments, deliverables and notes.
2. `2026_12_07_162328_extend_booking_operational_records.php`: scoped quotation reference, cancellation evidence, deliverable responsibility/type/shoot relationships and private document metadata.

Both refuse destructive `down()` recovery. No existing business rows are backfilled or rewritten. The second migration references existing Finance/Identity tables, so it requires those schema prerequisites. Source tests rehearse schema creation only in guarded in-memory SQLite; PostgreSQL migration rehearsal remains an explicitly authorized operational step.

## Implemented source workflows

- Paginated searchable Events listing with status, client, Lead and shoot-date filters, sort, list/board/calendar selection, real aggregate counters, client names, derived shoot dates, next shoot, active assignment count, completed/active deliverables and permission-filtered agreed value. Board displays the selected paginated dataset; it does not claim to load the entire agency.
- Shared New Event drawer: Event title/type, existing client selection and existing Clients creation form, optional Lead, venue, description, multiple shoot rows, configured crew requirements, optional custom package, service quantities/rates, discount, explicit tax, agreed instalments, deliverables and internal notes. Nested writes are transactional. Drafts may remain incomplete. Save-and-confirm validates confirmation separately; if confirmation fails after draft persistence the saved Event can be opened, rather than creating another engagement.
- Shoot creation, editing/rescheduling, duplicate-as-new, cancellation, start and completion. Complete timestamps carry an explicit offset and an agency timezone. Duplicate rows receive new UUIDs only when persisted; existing shoot updates use expected revisions. Cancellation preserves historical assignments and releases their active reservation through shoot status.
- Event overview and update drawer; lifecycle review, confirmation, progress, post-production, completion, cancellation, reopening, archival/restoration. Completion blocks on incomplete shoots, incomplete deliverables and unfilled crew requirements; it does not imply financial settlement.
- Crew: configured role/quantity requirements, active member search, assignment, removal and replacement through remove plus reassign. Remaining slots are calculated from active assignments. Conflicts and revision failures are shown in request feedback. No automatic override, freelancer sending, reservation or rates workflow is enabled.
- Deliverables: configured type, associated shoot, responsible member, deadline, description/notes, explicit status transitions, completion timestamp, reopen and archival. List responses batch-resolve names, identify overdue items using the agency date and respect `show_deliverable_deadlines` presentation. Completed and Delivered remain distinct explicit staff assertions.
- Notes: plain text, author, timestamps, revision and archival. Initial internal notes enter this same notes workflow. Vue escapes text; no arbitrary HTML is rendered.
- Documents: private local upload/list/download, label change, archival/restoration, MIME/size validation, checksum verification, tenant scope and attachment/nosniff response headers. Archival retains bytes. Metadata never exposes the storage path. No public sharing or external upload is introduced.
- Accepted-quotation review/conversion: uses Finance's `AcceptedQuotation` public contract and exact accepted revision; preserves client/Lead, amounts, currency, terms, payment schedule and private document reference. Agreed deliverables are copied. Missing shoot times are reviewed explicitly; services do not silently create guessed schedules. The agency lock and unique quotation/revision constraint prevent duplicate engagements. Original quotations and revisions are never rewritten.
- Client profile Events section and Create Event action; Lead associated-Events/Create Event actions; accepted Quotation Create/Open Event review. These links require the current capabilities and reuse existing session/agency scope.
- Existing Crew Big Dates/One Day consume the authoritative `BookingSchedule` adapter. Outputs include real shoots, times, venue, assigned member names and open requirements. Multi-day intervals use an inclusive display end date derived from an exclusive timestamp boundary.
- Dashboard Total Shoots and Today's Shoots consume Bookings data. Weekly starts Monday; Monthly and Yearly use calendar boundaries in the agency timezone. Total Shoots counts nonarchived, noncancelled operational engagements with scheduled/in-progress/completed shoots whose start falls in the selected half-open period. Today includes shoots overlapping the local day. Revenue/pending remain null until the Payments ledger exists. Existing four metric labels are preserved.

Custom package arithmetic reuses `QuotationDefinition` and `QuotationCalculator`; frontend previews reuse the existing quotation pricing/service editors and exact-decimal calculator. There is no authoritative package catalog in the current source, so custom packages remain independently usable. Confirmed or converted commercial snapshots cannot be silently amended through ordinary Event editing.

## Scheduling and concurrency

All timestamps persist in UTC. Scheduling intervals are **half-open `[start,end)`**: adjacency is permitted, zero/inverted intervals are rejected, overnight and multiday intervals work. Browser wall-clock inputs resolve against the agency's IANA zone; DST gaps and ambiguous local times fail explicitly.

Assignments, reschedules, removals, lifecycle writes and Workforce leave decisions serialize using the same selected agency row lock inside a database transaction. Assignment checks revalidate membership, identity readiness, project/shoot state, revision, role capacity, overlapping active commitments and approved leave. Reschedules check every retained assignment and require explicit confirmation. Leave approval also rejects existing active shoot commitments under this lock. Working hours and holidays are context, not an invented prohibition.

This is the implemented concurrency strategy, **not evidence of executed concurrent PostgreSQL tests**. `PGSQL_TEST_APPROVED=no` is preserved; that guarded test suite has not been enabled or bypassed. A dedicated authorized scratch rehearsal and concurrent PostgreSQL verification must precede a stronger claim.

## Lifecycle rules

Event: Draft → Confirmed → In progress → Post-production → Completed. Draft/Confirmed/In progress/Post-production may cancel; Completed/Cancelled may explicitly reopen to Draft with a reason. Archive/restore is separate and limited to inactive terminal/draft states. Confirmation requires an active linked client and at least one shoot. Cancellation and rescheduling preserve evidence; no attendance, receipt, client notification or gallery is generated.

Shoot: Draft → Scheduled → In progress → Completed, with cancellation from an active state. A cancelled/completed shoot cannot be silently rescheduled. Create a new shoot when necessary to retain history.

Deliverable: Pending → In progress → In review/Completed; In review may return to In progress or complete. Completed may explicitly become Delivered or reopen. Delivered may reopen. Active work may cancel, and Cancelled may return to Pending. A new deliverable cannot begin as delivered/completed.

## APIs

All APIs use same-origin Sanctum/session middleware, explicit agency selection, server capabilities, `X-Pixera-Agency`, no-store responses, validation, transactional writes, scoped lookups and revision checks. No browser bearer storage is introduced.

Prefix: `/api/v1/projects`.

| Method | Suffix | Purpose |
| --- | --- | --- |
| GET / POST | empty | Paginated listing / nested draft creation |
| GET | `calendar` | Bounded selected range; status/Event/member filters; paginated |
| GET | `dashboard` | Selected period shoot aggregate and today's shoots |
| GET | `members`, `options` | Bounded active member search / configured classifications |
| GET | `{project}/overview`, `/shoots`, `/crew`, `/deliverables`, `/payments`, `/documents`, `/notes`, `/activity` | Selected section only |
| PATCH | `{project}` | Revision-checked metadata and draft commercial editing |
| POST | `{project}/lifecycle` | Explicit transition/review |
| POST / PATCH | `{project}/shoots`, `{project}/shoots/{record}` | Create / edit or reschedule |
| POST | `{project}/shoots/{record}/status` | Explicit shoot transition |
| POST | `{project}/shoots/{record}/assign` | Validated crew assignment |
| POST | `{project}/assignments/{record}/remove` | Historical removal/replacement step |
| POST / PATCH | `{project}/deliverables[/{record}]`, `{project}/notes[/{record}]` | Content workflows |
| POST / PATCH | `{project}/documents[/{record}]` | Upload / label/archive/restore |
| GET | `{project}/documents/{record}/download` | Authorized attachment download |
| GET / POST | `quotations/{quote}/conversion` | Accepted-revision review / idempotent conversion |

Browser shell: `/events`, `/events/calendar`, `/events/{uuid}`, and `/events/{uuid}/{overview|shoots|crew|deliverables|payments|documents|notes|activity}`. The sidebar label is Events. Guarded `/projects` paths redirect to their canonical equivalents with query parameters preserved. The authenticated shell remains available when Bookings is disabled so it can show an honest unavailable state; business APIs remain disabled and fresh capability checks remain authoritative. Source frontend uses lazy workspaces, lazy detail sections and cancellation/generation checks. Lookup drawers fetch only when opened.

Permissions are the twelve keys in `BookingPermissions::ALL`: `projects.view`, `projects.create`, `projects.update`, `projects.lifecycle`, `projects.convert`, `projects.events.manage`, `projects.crew.manage`, `projects.deliverables.manage`, `projects.financial.view`, `projects.documents.manage`, `projects.notes.manage`, `projects.archive`. No automatic grants were made to existing employees or roles.

## Actual local inspection

Read-only checks on 2026-12-07 confirmed:

- Herd site `http://pixera.test` resolves to `/Users/etenapplestores/Development/Technest/Pixera`, branch `richa`, HEAD above; Herd PHP 8.5.
- Effective connection: PostgreSQL `127.0.0.1:5432`, database `pixera`, schema `public` (verified via a transaction set READ ONLY and rolled back).
- Finance migration `2026_12_07_105927_create_finance_quotation_tables` is applied, batch 4.
- No `booking_%` tables or Bookings migration ledger entries exist.
- Identity, administration, Settings and Workforce flags are true; Bookings is false; config is not cached.
- Existing active initial administrator role: `01a24f1a-af20-7e62-9379-d4fa7a5feebc`, agency `01a24f1a-af11-7e51-b326-0096627ffea6`. Existing `projects.*` grant count is zero.

No record content, passwords, stored keys or private environment values were printed.

## Reviewed activation sequence — explicitly approved and executed below

Section 49 of the full Events/Bookings request requires explicit authorization for live operations. Approve the following bounded sequence as one operation; do not interpret source implementation approval as a live migration or credential-change grant.

1. Reverify the above checkout/HEAD and PostgreSQL identity immediately before writes. Confirm both migration files/checksums, required Identity/CRM/Finance/Workforce tables, the initial administrator's active membership/role and unchanged `PGSQL_TEST_APPROVED=no`. Abort on a different target, changed prerequisite or unexpected pending schema.
2. Establish a brief local maintenance/write-exclusion window, including any active queue workers. Create a new owner-only directory under `/Users/etenapplestores/Library/Application Support/Pixera/Backups/` (mode 0700, files 0600) with a unique `events-YYYYMMDD-HHMMSS` name. Never overwrite prior backups.
3. Create a custom-format `pg_dump` of **only** `127.0.0.1:5432/pixera`, using the existing private connection in process memory. Backup `.env`, `storage/app/private`, `storage/app/public`, applicable runtime configuration/cache state, and the source/migration/lockfile hashes. Do not display credentials or put passwords in command arguments or repository files. Record SHA-256 for each artifact and verify `pg_restore --list` readability. Fingerprint existing business/identity tables and private media without printing their contents.
4. Create one verified-new empty scratch database, named `pixera_events_rehearsal_YYYYMMDD_HHMMSS`. Restore the complete dump into it with `pg_restore --exit-on-error --no-owner --no-privileges`. Verify restored table fingerprints/media checksums match. Use process-level `DB_DATABASE`/`DB_URL` overrides for this database; never edit the live private environment for rehearsal. Verify the effective scratch database before each migration command.
5. Rehearse exactly these two commands against scratch, then verify new tables/FKs and unchanged baseline fingerprints:

   ```sh
   php artisan migrate --path=database/migrations/2026_12_07_160753_create_booking_project_tables.php --force --no-interaction
   php artisan migrate --path=database/migrations/2026_12_07_162328_extend_booking_operational_records.php --force --no-interaction
   ```

   These commands are **not** a request to run them against the currently configured live connection before approval. Synthetic mutable workflows stay in scratch. Ordinary PostgreSQL tests remain guarded; this approved operational rehearsal does not change `PGSQL_TEST_APPROVED`.
6. Only after successful restoration/rehearsal and a second live-target check, apply those same two reviewed paths to live. Do not run an unrestricted pending-migrations command. Compare preserved identity, employee, membership, role, client, Lead, quotation, attendance, Settings and media fingerprints, excluding only explicitly approved new catalog/grant/audit additions.
7. Within one audited transaction, insert the twelve implemented `projects.*` permission catalog keys if absent and grant only those twelve keys to the single verified initial administrator role/agency above. Preserve all existing pivots/roles and grant nothing to other employees. Check affected grant count and current role/membership eligibility immediately before commit. Retain the exact prior/new grant inventory for recovery.
8. Change **only** `PIXERA_BOOKINGS_ENABLED=true` in the existing private runtime configuration. Preserve credentials, APP_KEY, all other feature flags and `PGSQL_TEST_APPROVED=no`. Refresh only relevant config/route caches using `php artisan config:clear` and `php artisan route:clear`; keep private backups of the prior state. Rebuild assets from source if necessary, reopen local writes/workers after preservation checks, and verify authenticated sidebar/refresh/history/API scope.
9. Use the authorized owner's normal authenticated browser session for real read-only navigation. Use restored scratch for synthetic create/edit/confirm/reschedule/crew/conflict/deliverable/document/note workflows. Capture desktop/tablet/mobile screenshots and record owner visual acceptance.

### Failure and recovery

- If backup checksum, empty-scratch identity or restoration checks fail, stop before live migration/grants/flags.
- If migration rehearsal fails, leave live unchanged and fix/rehearse source. If a live migration fails, keep Bookings disabled and examine its transaction/ledger; do not run rollback/reset/fresh or drop populated tables. Use a reviewed forward correction.
- If activation verification fails, set only Bookings back to its recorded false value, refresh relevant caches, and remove only the newly added twelve role-permission pivots using the captured inventory. Preserve audit/history and existing catalog keys. Resume unaffected modules only after checks.
- Restore an entire backup into a **new** empty recovery database, verify all fingerprints and media hashes, and obtain a reviewed switch plan if database replacement is necessary. An in-place destructive restore is not preauthorized.
- Never regenerate APP_KEY, overwrite media, delete historical schedules, broaden grants or restore old credentials merely to make verification pass.

## Verification evidence and limitations

The focused Events API tests cover nested persistence/rollback, exact pricing, lifecycle/revision blockers, private documents, notes/deliverables, bounded calendar, real crew assignments, overlap/adjacency, approved leave, foreign identifiers, revoked permissions, audit rollback, rescheduling conflict rollback, accepted immutable quotation conversion, duplicate prevention and Dashboard cancellation behavior. Frontend tests cover IANA/DST/overnight inputs, selected-section loading, selected Calendar requests, disabled runtime, scoped CSRF transport and real zero shoot totals. Source checks do not certify visual or concurrency behavior.

Query measurement: listing performs **12 queries with one Event and 12 queries with 24 Events**, including middleware/authorization and scoped label work. The test also proves 20-row pagination. This is an isolated SQLite query budget, not a PostgreSQL execution-plan/latency result.

Final verification on 2026-12-08 passed **647 Pest tests / 2,980 assertions** and **167 frontend tests**. The final full Pest run took 25.672 seconds. The 20 focused Events API tests passed 219 assertions. Production Vite build, syntax checks for 39 changed/new PHP files, Pint, tracked/untracked source whitespace checks and dependency lockfile agreement pass. All 139 installed Composer packages match composer.lock. Final entry JavaScript is 62,060 bytes and application CSS is 75,264 bytes; task-entry bundle bytes were not captured, so no task-entry before/after comparison is claimed. Composer validation/platform checks pass; current online security audit reports zero advisories. PHPStan remains deferred. PowerShell source-security/export checks cannot run because `pwsh` is absent; no checks were weakened and no dependency was installed.

Browser evidence: native Chrome inspection failed because Computer Use permissions are not granted. The in-app browser subsequently reached the actual `http://pixera.test/projects` and observed the expected **404 while Bookings is disabled**; this is not an authenticated Events screenshot or UI acceptance. The temporary check tab was closed. After activation the in-app browser may be usable for manual sign-in and workflow screenshots. No screenshot of a completed live Event workflow is claimed.

Genuine owning-module dependencies remain Payments/Receipts, external freelancer requests/reservations/rates, package catalog, Google Drive and Galleries/public sharing. Local private documents and internal crew scheduling do not depend on those integrations. No synthetic records were added to the live database. No dependency changes, staging, commit, push or merge occurred.

## Approved local activation evidence — 2026-12-08

Owner approval explicitly covered the private backup, new scratch restoration, two scoped migrations, twelve initial-administrator grants, the Bookings flag and authenticated verification.

- Verified backup directory: `/Users/etenapplestores/Library/Application Support/Pixera/Backups/events-20261208-050139-45dce5` (private owner-only files). `manifest.json` holds artifact SHA-256 hashes, original table fingerprints, media hashes, reviewed migration hashes, applied paths and exact new grants. Credentials are contained only in the private environment backup, never in this document or command arguments.
- Restored database: `pixera_events_rehearsal_20261208_050139_2c72b8`. All **43 original tables** matched the source fingerprints; all **49 media files** matched after archive extraction. Earlier failed media-archive attempts were retained privately and were not used to authorize activation. The successful archive uses literal-file handling, preserving existing AppleDouble files as files.
- Both reviewed migrations succeeded in scratch without changing any pre-existing business table. Authorized synthetic scratch workflows exercised idempotent creation, confirmation, overnight shoots, assignment, overlap denial, adjacent assignment/rescheduling, exact UTC round trips, notes, deliverables and Workforce reads. All synthetic mutations were rolled back. This operational rehearsal does not enable the guarded PostgreSQL test suite or establish simultaneous-request concurrency coverage.
- The rehearsal exposed PostgreSQL session timezone `Asia/Kolkata` causing offset-free UTC bindings to shift instants and miss conflicts. Bookings now persists and compares scheduling timestamps as explicit UTC ISO strings. The corrected rehearsal rejected overlap, accepted adjacency and preserved the exact intended instant. No database/server timezone or legacy records were changed.
- Live target rechecked as `127.0.0.1:5432/pixera/public`. Exactly `2026_12_07_160753_create_booking_project_tables` and `2026_12_07_162328_extend_booking_operational_records` were applied. All original rows matched their baseline fingerprints after excluding only the two new migration entries, new catalog/grant rows and the single activation audit entry. Original media checksums also matched.
- Exactly twelve `BookingPermissions::ALL` keys were granted only to the existing initial administrator role identified above. Existing roles and grants were preserved. Activation was audited as `bookings.runtime.activated`.
- Only `PIXERA_BOOKINGS_ENABLED=true` changed in the private environment; parsed unrelated values, including APP_KEY, matched the backup. Config/route caches were cleared and maintenance mode exited. Read-only post-check confirmed the effective flag, both migration entries and twelve grants. No PostgreSQL test approval was changed; the private `.env.testing.pgsql` file is absent, so its fail-closed runner remains unavailable.
- Application URL resolved by Laravel: `http://pixera.test/projects`. Actual authenticated browser verification and responsive screenshots remain pending owner sign-in. The earlier disabled-runtime 404 is historical evidence only.

Listing metrics are agency-wide, exclude archived engagements and do not inherit listing filters: Total Events counts all remaining statuses; In-progress Events counts `in_progress`; Completed Events counts `completed`; Upcoming shoots counts `scheduled` shoots starting at or after the current UTC instant under Confirmed/In-progress/Post-production engagements, with no arbitrary future cutoff. Event-type filtering is an exact match on the saved engagement type. The original aggregate `active` field remains compatible.

The calendar now uses half-open intervals in the agency timezone: midnight end times do not occupy the following day. Disabled workspace detail routes and automatic creation lookups make no feature requests.

## Changed file inventory

The following task files are unstaged. Generated production assets remain ignored.

```text
app/Modules/Bookings/Http/Controllers/ProjectController.php
app/Modules/Bookings/Http/Controllers/ProjectOperationsController.php
app/Modules/Bookings/Http/Requests/ProjectRequest.php
app/Modules/Bookings/Repositories/Projects.php
app/Modules/Bookings/Routes/api.php
app/Modules/Bookings/Routes/web.php
app/Modules/Bookings/Services/BookingAccess.php
app/Modules/Bookings/Services/BookingPermissions.php
app/Modules/Bookings/Services/BookingRules.php
app/Modules/Bookings/Services/CrewAssignments.php
app/Modules/Bookings/Services/ProjectChanges.php
app/Modules/Bookings/Services/ProjectContent.php
app/Modules/Bookings/Services/ProjectCreation.php
app/Modules/Bookings/Services/ProjectDocuments.php
app/Modules/Bookings/Services/ProjectLifecycle.php
app/Modules/Bookings/Services/ProjectPricing.php
app/Modules/Bookings/Services/ProjectReads.php
app/Modules/Bookings/Services/QuotationConversion.php
app/Modules/Bookings/Services/SchedulingInterval.php
app/Modules/Bookings/Services/ShootWrites.php
app/Modules/Bookings/Services/WorkforceSchedule.php
app/Modules/CRM/Contracts/ClientCatalog.php
app/Modules/CRM/Services/ClientDirectory.php
app/Modules/Finance/Services/AcceptedQuoteSnapshot.php
app/Modules/IdentityAndOrganizations/Repositories/EloquentAgencyWorkspace.php
app/Modules/IdentityAndOrganizations/Services/PermissionCatalog.php
app/Modules/IdentityAndOrganizations/Services/WorkforceDirectory.php
app/Modules/Workforce/Contracts/BookingCommitments.php
app/Modules/Workforce/Services/ApprovedLeaveConflicts.php
app/Modules/Workforce/Services/Leave.php
app/Providers/AppServiceProvider.php
config/bookings.php
database/migrations/2026_12_07_160753_create_booking_project_tables.php
database/migrations/2026_12_07_162328_extend_booking_operational_records.php
docs/development/projects-bookings-module.md
resources/css/app.css
resources/js/App.vue
resources/js/components/dashboard/StudioSummary.vue
resources/js/components/dashboard/TodayShoots.vue
resources/js/components/layout/studioNavigation.js
resources/js/composables/useIdentitySession.js
resources/js/features/administration/administration.js
resources/js/features/bookings/EventDetails.vue
resources/js/features/bookings/EventsWorkspace.vue
resources/js/features/bookings/bookingPresentation.js
resources/js/features/bookings/components/BookingLookup.vue
resources/js/features/bookings/components/EventCalendar.vue
resources/js/features/bookings/components/EventClientCreation.vue
resources/js/features/bookings/components/EventContent.vue
resources/js/features/bookings/components/EventCrew.vue
resources/js/features/bookings/components/EventDocuments.vue
resources/js/features/bookings/components/EventForm.vue
resources/js/features/bookings/components/EventMemberSelect.vue
resources/js/features/bookings/components/EventOverview.vue
resources/js/features/bookings/components/EventShoots.vue
resources/js/features/bookings/components/PackageFields.vue
resources/js/features/bookings/components/ShootFields.vue
resources/js/features/bookings/components/ShootRows.vue
resources/js/features/bookings/useEventDetail.js
resources/js/features/clients/components/ClientProfile.vue
resources/js/features/clients/composables/useClientsWorkspace.js
resources/js/features/dashboard/pages/DashboardPage.vue
resources/js/features/leads/components/LeadDetails.vue
resources/js/features/quotations/QuotationsWorkspace.vue
resources/js/features/workforce/pages/SchedulePage.vue
resources/js/services/identityApi.js
routes/api.php
routes/web.php
tests/Feature/BookingPersistenceTest.php
tests/Feature/BookingSchedulingIntervalTest.php
tests/Feature/EventDraftTest.php
tests/Frontend/bookings.test.js
tests/Frontend/dashboard.test.js
tests/Frontend/uiDesignSystem.test.js
```

## Approval checkpoint — 2026-12-08

The owner answered “Approve local Events activation” to the exact bounded request under section 49. The authorized sequence and preservation evidence are recorded above. Actual authenticated browser workflows and owner visual acceptance remain pending. All source changes remain unstaged on richa; no commit, push or merge was performed.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
