# Settings source implementation — 2026-12-04

## Current scope and activation

The owner explicitly requested: **wait for screenshots; continue independent source work**. No Settings page, layout, browser route, dashboard, sidebar or authentication screen is redesigned in this delivery. The eleven-tab visual implementation and desktop/tablet/mobile acceptance remain design-reference pending.

The source belongs to Identity and Organizations. Existing agency profile, private logo, employee, invitation and role APIs remain authoritative. New configuration is default-off through `identity.settings_configuration_enabled` / `PIXERA_SETTINGS_CONFIGURATION_ENABLED=false`. Neither a source migration nor passing SQLite tests authorize live activation.

## API inventory

All paths below have prefix `/api/v1/settings`. Routes require the existing identity runtime, administration and new Settings flags; Sanctum authentication, current eligible explicit agency context, existing CSRF handling and throttling apply. Every request, including GET, carries the captured `X-Pixera-Agency` header. A supplied header never establishes membership.

| Method/path | Purpose | Permission |
| --- | --- | --- |
| GET /studio | Read private brand preferences | agency.settings.view |
| PATCH /studio | Save brand preferences | agency.settings.update |
| GET /studio/cover | Stream authorized private cover | agency.settings.view |
| POST, DELETE /studio/cover | Replace/remove cover | agency.settings.update |
| GET, PATCH /notifications | Own global personal preferences | Current eligible member; no user-id parameter |
| GET /watermark | Read preview configuration | agency.settings.view |
| PATCH /watermark | Save preview configuration | agency.settings.update |
| GET /lists/{category} | Paginated current-agency list | agency.settings.view |
| POST /lists/{category} | Create list item | agency.settings.update |
| PATCH /lists/{category}/{item} | Rename, order, archive/restore | agency.settings.update |

Existing `GET /api/v1/employees` adds aggregate `summary` (total, applicable, joined) and honest team/day-rate availability. Applicable excludes removed memberships; joined requires active/ready membership and eligible identity. A sent invitation does not prove joining. Existing Crew/invitation/role workflows are reused.

Existing `GET /api/v1/agency/audit` supports date_from/date_to (agency-local calendar dates, converted to UTC half-open boundaries), actor_user_id, event, event-code search, page and per_page (maximum 100). Actor names are explicitly current display names, not historical snapshots; stable actor IDs remain. Details expose allow-listed field names/category/archive state, never raw change values or arbitrary nested JSON. Platform records remain separate.

## Storage and concurrency

Source migration: [create_standalone_settings_tables](../../database/migrations/2026_12_04_104442_create_standalone_settings_tables.php). No existing records are backfilled and no defaults are seeded.

- `agency_settings`: separate WhatsApp number, Instagram name, client-facing colour, description (160 characters), about text, private cover reference and optional deliverable-display preference.
- `agency_watermark_settings`: typed mode, position, size/opacity percentages and white/dark colour. This is configuration, not gallery delivery enforcement.
- `user_notification_preferences`: personal topics and explicit quiet hours/timezone; unset topics remain null. Security/recovery notices cannot be disabled.
- `agency_master_items`: UUID identity, agency/category scope, normalized unique name, ordering and archive timestamp. Categories: lead_sources, teams, crew_roles, deliverable_types, leave_types. These labels grant no authorization.

Writes require `expected_revision`: 0 for absent configuration/new items, otherwise the last read revision. Agency-row locks serialize agency edits, fresh permissions are checked inside the transaction, and revisions reject lost updates with HTTP 409. Personal writes also lock the user and revalidate eligibility. Audit failure rolls back persistence. Archiving preserves IDs and reserves names; there is no delete endpoint. Future references must use agency-scoped constraints and validate the required category.

Private cover uploads accept JPEG/PNG/WebP, up to 4 MiB and 4096×4096 pixels. Technical input limits are bounded implementation controls, not approved business media-delivery limits. Storage references never enter responses. Failed replacement cleans the new file while retaining the old reference; post-success cleanup failures produce sanitized warnings requiring operational retry.

## Frontend state and transport

[Settings helpers](../../resources/js/features/settings/settingsCatalog.js) preserve exact eleven-tab names and proposed paths, including the existing /settings/agency alias. This catalog does not register browser routes or grant authority.

The [API adapter](../../resources/js/features/settings/api/settingsApi.js) reuses the existing first-party Sanctum/CSRF transport; it performs no eager tab fetches. [Form state](../../resources/js/features/settings/composables/useSettingsForm.js) projects explicitly editable fields, deduplicates work, preserves recoverable drafts, rejects blind conflict retries and ignores obsolete responses on agency changes. Screens must compose these helpers after screenshot approval.

[Watermark preview](../../resources/js/features/settings/watermarkPreview.js) uses local browser image/canvas APIs, releases object URLs, bounds canvas output to 1600 pixels per dimension and repeated placement to 36 marks. It uploads nothing and modifies no original. Preview inputs are bounded to 20 MiB and decoded dimensions 12000×12000. Browser decoding/memory and visual responsiveness remain unverified; unit tests are not visual acceptance.

## Pending capabilities and decisions

| Subtab/capability | Current disposition |
| --- | --- |
| Studio | Brand/cover source implemented, schema and interface activation pending; existing profile/logo/regional UI preserved |
| People | Existing management preserved; aggregate counts added; redesign pending screenshots |
| Notifications | Personal preference source implemented; interface/schema pending; no push or business delivery |
| Watermark | Configuration and local-preview helpers implemented; interface/schema pending; no guest-output or delivery policy |
| Lists | Scoped persistence/API source implemented; interface/schema pending; no proposed defaults seeded |
| Activity Log | Existing authorized API enhanced; visual redesign pending screenshots |
| Plan | Commercial catalog, prices, entitlements and activation pending; no fabricated plan state |
| Invite a Studio | Referral/reward rules pending; no codes, URLs, QR or rewards generated |
| Google Drive | OAuth architecture/credentials/activation pending; no Google connection |
| Excel Import | Owning modules and safe import rules pending; no workbook processing |
| AI Assistant | Design/provider/data-sharing decisions pending; no external processing |
| Working hours | Overnight and overtime rules pending; no persistence or payroll behavior invented |
| Office location | Attendance/privacy approval pending; no location collection |
| Public brand page | Publication and public-media rules pending; no public URL |

## Operational procedure

Do not run the migration during this task. Before future activation: review the exact target/privileges/TLS and migration, obtain operational authorization, take and verify a private backup, execute only the reviewed incremental migration, verify PostgreSQL constraints and concurrency through the guarded suite, then separately authorize the configuration flag. Keep PGSQL_TEST_APPROVED=no until its established process passes. No destructive rollback is supplied; recovery requires a verified backup or separately reviewed forward fix. Disable the feature before any recovery while preserving its data.

Screenshots and working-hours decisions are still required. No additional general foundation approval is requested.

## Verification

Fresh results from the resumed execution are recorded in [quality gates](quality-gates.md). SQLite tests demonstrate application behavior, not PostgreSQL constraint/concurrency compatibility. PHPStan persistence remains deferred; no recovery attempted. No live database, private environment, dependency, archive, staging, commit or push operation is performed by this Settings continuation.

## Frontend integration continuation

The next request states that ten screenshots were supplied. The accessible attachment directory contains only Pasted text.txt, and a hidden/ignored-aware image/PDF search found no design references in the project source. Exact reference paths have been requested; this is an attachment-access gap, not a claim that the owner has not prepared designs. No screenshot matching or eleven-page completion is claimed.

The new useSettingsPreferences composable connects Studio, personal Notifications and Watermark form state to the existing createSettingsApi adapter. It performs no eager requests, preserves captured scope and revisions, and uses explicit editable-field contracts. Submission now projects editable fields again, preventing incidental display flags or identity fields from leaking into mutation payloads. Five new frontend integration tests exercise these real transport boundaries using synthetic responses; they are not live PostgreSQL or browser acceptance. Existing pages remain unchanged.

### Queue platform boundary

Horizon process supervision requires Linux/Unix with pcntl and posix, plus the approved Redis connection/client and deployment supervision. Native Windows does not satisfy those Horizon requirements. Do not bypass Composer requirements, remove Horizon or change production architecture for Settings. Isolated tests use the existing sync queue with array mail/cache/session drivers. For separately authorized local background processing, Laravel queue:work may be used with an already configured supported connection; worker timeout/signal behavior on Windows differs from Linux. No worker or job is executed by this task.

### Future activation checklist

The Settings migration remains 2026_12_04_104442_create_standalone_settings_tables.php. Review the exact target and backup/recovery evidence, obtain operational approval, then run only the reviewed incremental migration with --database=pgsql and --path=database/migrations/2026_12_04_104442_create_standalone_settings_tables.php. Identity runtime and administration must already be approved; PIXERA_SETTINGS_CONFIGURATION_ENABLED remains false until separate activation authorization. Verify constraints through the guarded PostgreSQL process, then test authorized saves, revisions, cross-agency denial, private covers and audit rollback. Keep PGSQL_TEST_APPROVED=no until the existing safety approval procedure passes. Neither the task nor these instructions execute or authorize live database operations.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
