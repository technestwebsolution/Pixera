# Leads management

## Delivery status and authority

Work started on `richa` at `cd90d06306bec11b1f250e168c9aa9a77a494476`, preserving the existing uncommitted Crew integration work. The owner supplied the Leads workflow and approved the written layouts when screenshots were unavailable. The implementation belongs to CRM under ADR-001 and ADR-002 and consumes Identity and Organizations through its public `LeadDirectory` and `AgencyWorkspace` services. It introduces no client identities or downstream bookings.

Automatic approval review rejected the proposed private backup and restoration rehearsal. On clarification, the owner explicitly selected **Continue source verification only**. That source-only limit was superseded by the owner’s subsequent explicit local activation prompt. The activation evidence below records the operations actually completed. The starting Settings, Workforce and Attendance activation is retained.

| Milestone | Status |
| --- | --- |
| CRM persistence, API and security source | Implemented and isolated SQLite verified |
| Vue routes, sidebar, forms and independent workflow | Implemented and source browser verified |
| Local database migration and runtime activation | Completed on the verified local target |
| Actual authenticated Herd Leads acceptance | Navigation, reads and empty create drawer verified; live mutations deliberately excluded |
| Owner visual acceptance | Pending |
| Clients, Quotations and Bookings integration | Pending owning modules |

## Source architecture

- `app/Modules/CRM/Contracts/LeadReads.php` defines the read boundary. `LeadRepository` owns tenant-scoped queries. It uses Laravel's query builder, with one batched window query for board rows and one aggregate query for column totals. There is no query per lead.
- `LeadWrites` serializes writes on the agency row using Identity's public directory, rechecks current permissions within the transaction, validates source/member references, checks revisions and writes business activity plus the existing security audit atomically.
- `LeadRequest` rejects unexpected fields and validates filters against fixed enumerations. `LeadResource` exposes editable/display fields and omits request hashes, tenant IDs and identity authority.
- `LeadDirectory` owns the Identity-side queries for active source lists, eligible members, display names, currency and timezone. Source and assigned-member names are snapshotted to preserve attribution after later renaming or eligibility changes.
- `LeadsWorkspace.vue` composes lazy Board, Table and Details views and shared forms. `useLeadsWorkspace` handles scoped transport, query state, debounced search, cancellation and duplicate-submit prevention. The agency-keyed parent clears this state on an agency switch.

Version-sensitive implementation was checked against installed Laravel 13.44.1 source and executable isolated tests because Boost's documentation search tool was unavailable. No dependencies were installed or upgraded.

## Database design

The single additive source migration is `2026_12_07_092643_create_crm_lead_tables.php`.

| Table | Responsibilities and constraints |
| --- | --- |
| `crm_leads` | UUID identity and agency ownership, contact/event data, source and assignment snapshots, stage, revision, archive state, request key/hash and actor attribution. Agency/request keys are unique. Composite foreign keys prevent foreign-agency sources and members. |
| `crm_lead_follow_ups` | Agency/lead-scoped date, active/completed/cancelled lifecycle and completion notes. A partial unique index permits at most one active follow-up per lead. |
| `crm_lead_activities` | Append-only application history with actor name snapshot, event, plain-text message and timestamp. Composite agency/lead ownership and indexed bounded pagination. |

Money uses a nullable integer count of currency minor units. The supported currency list comes from existing agency preferences. JPY accepts whole units, and the remaining supported currencies accept up to two decimal places. Input conversion and formatting use decimal strings and integer operations without floating-point calculations. No monetary representation for Finance, revenue or payroll is established by these estimates. The technical per-enquiry bound is nine whole digits. Unknown values remain null. Summaries and board columns aggregate separately by currency. Value sorting groups currencies rather than comparing unlike units.

The migration depends on the existing Identity, administration and standalone Settings tables. It seeds no business data and refuses unattended destructive rollback. No applied migration was edited.

## Browser routing and loading

| Browser route | Mounted behavior |
| --- | --- |
| `/leads` | Pipeline summary, Board or Table, search, filters and create/edit drawers |
| `/leads/{uuid}` | Lead overview, activities, follow-up history and authorized actions |
| `/leads/follow-ups` | Agency-local Today, Upcoming, Overdue, Completed and Cancelled filters |

Sales → Leads targets `/leads` when the authenticated workspace exposes `leads.view`. Routes register only when Identity runtime, administration and Leads runtime are enabled. Direct URLs, query parameters and history restoration use the existing workspace navigation. The main page fetches only its selected view and the separate summary, for two initial Leads requests. Details fetches one response. Form/filter lookup options load only on demand.

Search is debounced by 300 ms. Request cancellation and generation checks reject obsolete responses. Board load-more pages retain already displayed rows. Board and Table share query filters and never fetch simultaneously. Table and follow-up pages contain 20 records. Board columns contain at most 20 rows per stage per request, fetched in a batched window query. Activities and follow-up history use independent 25-row pagination. Source/member options use 50-row pages and preserve already loaded selections.

## API contracts

All endpoints use the existing web/Sanctum session transport, CSRF for mutations, explicit eligible agency context and a matching `X-Pixera-Agency` header on every read and write. All require `leads.view`, plus the specific mutation permission.

| Method and path under `/api/v1/leads` | Function |
| --- | --- |
| GET `/` | Paginated Table result |
| GET `/board` | Bounded stage columns and separate-currency values |
| GET `/summary` | Open pipeline, due-today, won-month and stage aggregates |
| GET `/options` | Scoped source/member choices, agency currency and timezone |
| GET `/duplicates` | At most five same-agency normalized phone/email matches |
| GET `/{lead}`, GET `/{lead}/activities` | Overview with bounded business and follow-up history |
| POST `/` | Idempotent creation with `request_key` UUID |
| PATCH `/{lead}` | Editable contact/event/value/source/assignment/notes fields |
| PATCH `/{lead}/stage` | Confirmed stage/outcome/reopening |
| PATCH `/{lead}/assignment` | Assign, reassign or unassign |
| POST `/{lead}/notes` | Append a plain-text note |
| POST `/{lead}/archive`, POST `/{lead}/restore` | Preserve and hide/restore the complete lead history |
| GET `/follow-ups` | Paginated active or historical follow-ups |
| POST `/{lead}/follow-ups` | Schedule one active follow-up |
| PATCH `/{lead}/follow-ups/{followUp}` | Reschedule the scoped active follow-up |
| POST `/{lead}/follow-ups/{followUp}/complete` | Complete with optional notes |
| POST `/{lead}/follow-ups/{followUp}/cancel` | Cancel with optional notes |

Reads return a `data` envelope. Pagination includes `data`, `total`, `current_page`, `last_page` and `per_page`. Details adds the lead, agency-local server date and independently paginated histories. Mutations return the updated details and current revision. Every existing-record mutation requires `expected_revision`; stale writes return 409. Invalid fields return the existing 422 validation shape. Foreign record identifiers return 404, and unauthorized capabilities return 403.

Filtering supports search, stage, source, assigned membership, own leads, archive state, event and follow-up ranges, follow-up status, and allow-listed sort/direction. Default order is newest creation first with UUID secondary ordering. Follow-up statuses use the server's agency-local calendar date. Completed/cancelled filters search history, whereas the next-follow-up date always refers to the active entry.

## Permission and lifecycle rules

The nine implemented keys are `leads.view`, `leads.create`, `leads.update`, `leads.assign`, `leads.change-stage`, `leads.follow-ups.manage`, `leads.notes.create`, `leads.archive`, and `leads.restore`. The unused conversion permission is deferred with its downstream integration.

Creation defaults to New. Open stages are New, Contacted, Meeting and Quoted. Won/Lost outcomes require explicit UI confirmation. Lost and reopening require a meaningful reason. Every stage change records previous and next stages and reason. Assignment never grants authority. The same contact can submit multiple events; duplicates generate a warning and require explicit review in the form, with no automatic merge or identity linkage. Same-key retries return the original record, while changed payloads under the same key return 409.

Archive preserves all history and excludes the lead from default lists, open totals and follow-up actions. Restore preserves its stage and next-follow-up date, so a previously active follow-up can become overdue after restoration. Archived leads reject edits until restored. There is no deletion endpoint.

Activities hold business descriptions and approved notes for authorized viewers. Security audit entries hold the actor, action and target without raw contact or note values. Both are transactional. No external reminders, emails, WhatsApp sends or calls occur automatically. Call/email/WhatsApp links require deliberate user action; WhatsApp requires an explicit international number.

## Shared Vue components

The new `UiDrawer` is a native modal dialog with a right-side desktop panel, mobile full-width presentation, focus restoration, Escape handling and sticky footer slots. It fetches no feature data. Leads reuses `UiButton`, `TextInput`, `UiSelect`, `UiTextarea`, `UiCard`, `UiDataTable`, `UiStatusBadge`, `UiPerson`, `UiRequestState`, `UiPageLink`, `EmptyState` and `ListPagination`. All theme values belong in the central CSS file.

A parent imports shared controls and handles the form event. `v-model` keeps the field in Vue state, and `@submit.prevent` stops a full page reload.

```vue
<script setup>
import { ref } from 'vue';
import UiButton from '../../components/ui/UiButton.vue';
import TextInput from '../../components/ui/TextInput.vue';
const name = ref('');
const emit = defineEmits(['submit']);
</script>

<template>
    <form @submit.prevent="emit('submit', { name })">
        <TextInput id="enquiry-name" label="Full name" v-model="name" required />
        <UiButton type="submit">Save enquiry</UiButton>
    </form>
</template>
```

The real `LeadForm` is reused by create and edit. Its parent supplies initial values, scoped options and validation errors and listens for `submit` and `dirty`. The parent owns API submission, revision and idempotency keys.

## Future activation and recovery

The committed flag `PIXERA_LEADS_ENABLED` defaults to false. The owner subsequently authorized local activation, and it is now enabled locally as recorded below.

Before a later authorized activation, verify `127.0.0.1:5432/pixera/public`, take a private database/configuration/media backup, verify checksums and rehearse its restoration to an isolated scratch target. Review existing row fingerprints and all schema prerequisites. Apply only the reviewed migration with:

```sh
php artisan migrate --database=pgsql --path=database/migrations/2026_12_07_092643_create_crm_lead_tables.php --no-interaction
```

Verify its constraints, partial unique index and ledger entry before enabling the Leads flag. Reuse the existing explicit initial-administrator upgrade mechanism for the intended agency, review the exact nine-key permission difference and preserve unrelated roles and assignments. Rebuild assets and refresh only caches actually used by the runtime. Reauthenticate/reload workspace capabilities and perform the full live acceptance workflow.

On failure, disable Leads first and preserve data and evidence. Prefer a reviewed forward fix. Do not automatically roll back historical tables or restore the development database. Live restoration requires separate approval and reconciliation of writes after the backup. Keep `PGSQL_TEST_APPROVED` unchanged and never point the guarded test suite at the development database.

## Downstream contracts and manual acceptance

Clients must eventually own explicit, authorized and idempotent conversion. Quotations must own a lead-linked quotation operation and monetary rules. Bookings must own explicit booking creation. These integrations must accept verified agency/actor context and stable lead references, and return authoritative records. Manual Quoted/Won stages do not create those records or alter Dashboard revenue.

After activation, manually open Leads from Sales, create a clearly marked enquiry, refresh it, switch Board/Table with filters intact, edit and assign it, change stages, add a note, schedule/reschedule/complete/cancel follow-ups, mark an outcome, archive and restore it, and finally archive the test record. Verify agency isolation and permissions with a separate authorized test actor. Test direct detail and follow-up URLs, history navigation, dialogs and keyboard alternatives at desktop/tablet/mobile sizes. Do not trigger external contact links during acceptance.

Source screenshots use synthetic in-memory responses and are labelled as source previews. They do not establish local runtime or authenticated operational acceptance.


## Local activation and final verification — 2026-12-07

The owner explicitly superseded source-only scope and authorized the local backup, scratch restore, additive migration, nine scoped permission grants, Leads flag and authenticated browser checks. Tool approval accepted these operations. The effective target was verified as `127.0.0.1:5432/pixera/public` before writes.

A new restricted private backup under ignored `storage/app/private/runtime-backups/leads-20261207-101650` contains the custom PostgreSQL dump, media archive, configuration copy, SHA-256 checksums and complete table fingerprints. Restoration to the new empty `pixera_leads_rehearsal_20261207101651` database matched all 31 original table fingerprints. The reviewed migration passed there before application to the local database. The local ledger now includes `2026_12_07_092643_create_crm_lead_tables`; all three CRM tables exist. Backup checksums were reverified afterward.

The sole existing active initial administrator received exactly `leads.view`, `leads.create`, `leads.update`, `leads.assign`, `leads.change-stage`, `leads.follow-ups.manage`, `leads.notes.create`, `leads.archive` and `leads.restore`. The existing role-template service recorded the explicit upgrade. No unrelated permission was added. Only `PIXERA_LEADS_ENABLED=true` changed in private configuration; the comparison excluded that line and verified the rest unchanged. Configuration and route caches were absent, so rebuilding caches was unnecessary. Routes were verified through `route:list`.

Twenty-five original tables retained identical complete fingerprints, including users, agencies, memberships, roles, role assignments, invitations, Settings, list items and all Workforce tables. Expected changes were the migration ledger, permission catalog, administrator permission links, upgrade audit and runtime cache/session activity. Live CRM counts remain zero for leads, follow-ups and activities. No synthetic enquiry was saved under the real agency. No live restore or destructive migration ran. `PGSQL_TEST_APPROVED` remained unchanged; the isolated Pest invocation explicitly used `no`.

The scratch PostgreSQL HTTP workflow used array sessions/cache and a synthetic verified administrator inside one rolled-back transaction. It passed create/read/edit, money retrieval, stale-revision rejection, stage changes, note persistence, follow-up schedule/completion, search, Board and summary reads, archive/restore, activity history and stale-agency rejection. Initial harness attempts failed before the workflow due to session-driver bootstrap; setting isolated drivers before application bootstrap resolved that harness issue. All scratch synthetic records were rolled back.

The actual previously owner-authenticated Chrome session at Herd confirmed the Sales → Leads click opens `http://pixera.test/leads`, with active sidebar styling and no Coming Soon badge. Board, Table, empty New lead drawer, Follow-ups, back/forward and full refresh worked. Desktop 1440×950, tablet 1024×850 and mobile 390×844 had no document overflow. Real empty summaries showed zero counts and an unknown-value dash rather than fabricated amounts. Actual screenshots are `leads-live-desktop.png`, `leads-live-board.png`, `leads-live-table.png`, `leads-live-new-drawer.png`, `leads-live-tablet.png` and `leads-live-mobile.png` in the chat visualization directory. Existing `leads-source-edit-drawer.png` remains a synthetic fixture preview, not live authenticated edit evidence. A live edit screenshot and live create/edit mutations were deliberately not produced because there are no real leads and the owner prohibited synthetic records under the real agency. Multi-agency browser switching was unavailable with the single existing membership; automated isolation coverage remains separate evidence.

Final regression: 540 isolated Pest tests / 2,213 assertions, 126 frontend tests, production Vite build, Pint, Composer validation, platform requirements and Git whitespace passed. Syntax passed for 13 CRM/configuration/migration PHP files. Composer audit reported zero advisories. Dependencies and lockfiles are unchanged. PHPStan remains deferred; PowerShell source-security/export checks cannot run because `pwsh` is unavailable. Nothing was staged, committed, pushed or merged.

Manual local URLs: `http://pixera.test/leads`, `http://pixera.test/leads?view=table`, `http://pixera.test/leads/follow-ups`, and `http://pixera.test/leads/{actual-lead-uuid}` after creating a genuine enquiry. Clients, Quotations and Bookings remain unavailable owning-module dependencies; independent Leads operations are active. Owner visual acceptance and a genuine live creation/edit workflow remain outstanding.


### Actual HTTP-origin defect corrected

Screenshot inspection revealed that the first New lead click did not open a drawer: `crypto.randomUUID()` is unavailable on the local HTTP origin. Leads now generates a secure version-four request UUID with `crypto.getRandomValues()` when the native UUID method is unavailable. A meaningful regression covers both paths. The full frontend suite advanced to 126 passing tests, and the production build passed again. Repeating the actual authenticated browser check produced a visible New lead modal with real agency member/source lookups and working close/Escape behavior; `leads-live-new-drawer.png` was replaced with this verified capture. The initial screenshot was not counted as acceptance.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
