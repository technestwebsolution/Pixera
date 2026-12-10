# Clients management

## Status and scope

Implemented source on `richa`, starting commit `cd90d06306bec11b1f250e168c9aa9a77a494476`, preserving the existing uncommitted Leads, Crew and Settings work. Owner-approved written layouts supply the design reference. CRM clients are tenant-owned contacts, never login identities or agency memberships. ADR-004 and deferred registered-client authentication remain unchanged.

The read-only local inspection verified `127.0.0.1:5432/pixera/public`, an existing Leads schema with zero lead rows, one initial administrator, no `crm_clients` table and no Clients migration ledger entry. The owner subsequently approved the consolidated Clients-specific activation request. Local activation is complete as recorded below; the real agency has no synthetic client records.

## Architecture and schema

`ClientReads`, bound to `ClientRepository`, owns scoped query-builder persistence reads. `ClientWrites` owns canonical transactional creation, updates and lifecycle, locking the agency before rechecking current capabilities. `ConvertLeadToClient` composes the existing lead transition service and client service in one transaction. Controllers use Form Requests, protected allow-listed fields and `ClientResource`; requests cannot choose agency or actors. Public `ClientCatalog`, bound to `ClientDirectory`, supplies bounded active-client lookup, canonical creation and authorized resolution for future modules. Request-derived inputs must use the documented validation contract; the canonical create service also checks client field limits.

The single incremental migration `2026_12_07_102526_create_crm_client_tables.php` adds:

- `crm_clients`: agency-owned UUID, name, normalized phone/email, city, internal notes, archive timestamp, revision, request UUID/hash, actor references and timestamps. Agency/request uniqueness protects retries. Contacts are deliberately not globally unique.
- `crm_client_activities`: agency/client composite reference, actor, event and timestamp, with bounded indexed history. Raw contact and note values are not copied into audit events.
- Nullable `crm_leads.client_id`, composite agency/client foreign key and index. Multiple leads may reference one client. Existing lead rows remain untouched.

Archive never deletes contacts or relationships. Destructive rollback deliberately refuses unattended execution. Recovery uses reviewed forward fixes or separately approved restoration.

## API and browser contracts

Browser shells `/clients` and `/clients/{uuid}` register only when Identity runtime, administration and Clients are enabled. `App.vue` lazy-loads the Clients workspace, and Sales → Clients uses `/clients` with `clients.view`. Existing session bootstrap is reused during navigation. All API calls capture the agency header; stale context returns 409, permission denial 403, foreign identifiers 404 and invalid input 422. Every update/lifecycle action requires `expected_revision`. Same-key retries return the original client; altered payloads under that key return 409.

Under `/api/v1/clients`:

| Method | Path | Result |
| --- | --- | --- |
| GET | `/` | Bounded 20-row directory, total and page metadata |
| GET | `/summary` | Actual total, active and archived counts |
| GET | `/duplicates` | Up to six same-agency contact matches |
| POST | `/` | Canonical idempotent creation |
| GET | `/{client}` | Profile fields |
| PATCH | `/{client}` | Revision-protected update |
| POST | `/{client}/archive` | Preserve and archive |
| POST | `/{client}/restore` | Restore |
| GET | `/{client}/leads` | Paginated authoritative related Leads, requiring `leads.view` |
| GET | `/{client}/activity` | Paginated client history, requiring `clients.activity.view` |

`POST /api/v1/leads/{lead}/convert` accepts `expected_revision` and either `client_id` or explicit `create_new`, with optional `duplicate_reviewed`. It requires Clients view, Leads view and change-stage; new creation additionally requires Clients create. Archived selections and stale revisions fail. A client link and Won transition commit with business/security audit together. A repeated conversion returns the linked client. A different linked target is rejected. Direct Won changes without the required client link reject when Clients runtime is enabled. Existing client contacts are never overwritten; a lead exceeding client field limits requires selecting/creating a valid client first. No project, invoice, payment or login identity is created. Linked Leads appear only on the selected profile tab, and converted lead details offer View client.

## Validation and duplicate matching

Name is trimmed and required, maximum 150; city 120; email RFC-valid and maximum 254; notes 5,000. Optional blanks normalize to null. Phone removes presentation spaces, parentheses, dots and dashes, permits 6–15 digits with an optional leading plus, and invents no country code. Email is lowercased. WhatsApp and external messaging are not sent automatically.

Matching uses exact normalized phone/email inside the selected agency, including archived contacts for review. Names establish no identity. Matching records require explicit separate-client confirmation. If phone and email identify different clients without a common matching client, creation/update fails even with confirmation. The write-side check is repeated after the agency lock, independent of the bounded preview. No automatic merge or contact overwrite occurs.

## Vue and loading

`ClientsWorkspace` composes canonical `UiDrawer`, `UiButton`, `UiCard`, `TextInput`, `UiSelect`, `UiTextarea`, `UiDataTable`, `UiPerson`, `UiStatusBadge`, `UiRequestState`, `UiPageLink`, `EmptyState`, `ListPagination` and `ConfirmDialog`. `ClientForm` is shared by create/edit and reusable for future inline creation. `ClientDirectory`, `ClientProfile`, `ClientPicker` and the workspace composable keep feature behavior separate from generic controls. Styling uses central tokens; no alternate component library or dependencies were introduced.

The directory requests listing and summary only. Profiles request the profile plus only the selected supported Leads or Activity section. Unavailable sections fetch no related modules. Search is server-side, bounded and debounced by 300 ms. Cancellation and generation guards prevent stale responses after navigation/unmount; the agency-keyed parent discards state on switching. Drawers preserve drafts on failure, protect dirty closing/navigation, reuse native modal focus management and prevent duplicate submissions.

## Integration boundaries

Clients, Quotations, Events/Bookings, Finance and Galleries are separate owning domains. Their unimplemented sections display explicit unavailable states. Estimated lead values are never collected revenue. `ClientCatalog` is the canonical future selection/create boundary; archived contacts require explicit historical resolution and are excluded from new selection.

Settings → Excel Import currently has no shared workbook parsing/preview/processing infrastructure. The Clients adapter contract is: bounded validated rows `{name, phone?, email?, city?, notes?, request_key, duplicate_reviewed?}` passed through `ClientCatalog::create` under an authenticated captured agency. A future shared importer must validate workbook type/size and columns, neutralize spreadsheet formula execution/injection, preview matches and conflicts, require confirmation, bound processing, and report per-row failures using the same service. No second parser, upload endpoint, import permission or fake import-completed audit has been enabled. Client portal authentication remains gated.

## Reviewed activation and recovery procedure

1. Reconfirm the exact local target and prerequisites read-only. Verify `richa`, latest source checks and the migration ledger.
2. Create a fresh private PostgreSQL/configuration/media backup under ignored restricted storage; record checksums and fingerprints of every existing table. Restore to a new empty uniquely named scratch database and compare all fingerprints.
3. Rehearse only the new Clients migration there and verify constraints, existing lead preservation and isolated workflows.
4. Apply only `php artisan migrate --database=pgsql --path=database/migrations/2026_12_07_102526_create_crm_client_tables.php --no-interaction` to the verified local database.
5. Review the existing administrator's permission difference. Grant only `clients.view`, `clients.create`, `clients.update`, `clients.archive`, `clients.restore`, `clients.activity.view` through the existing explicit initial-administrator upgrade. Do not grant unimplemented import access or employee-wide access.
6. Change only `PIXERA_CLIENTS_ENABLED=true`; preserve APP_KEY, credentials, SMTP and `PGSQL_TEST_APPROVED`. Refresh only existing relevant caches and rebuild assets. Verify effective routes, flag, grants and preserved table fingerprints.
7. Verify actual authenticated Herd sidebar/directory/drawer at desktop, tablet and mobile. Workflow records belong only in an approved isolated context, never the real agency without separate authorization. Capture actual evidence separately from synthetic source previews.
8. On failure disable Clients, retain data/audit evidence and prefer a reviewed forward fix. Do not run destructive rollback, live restoration or remove historical relationships without separate authorization. Preserve the backup and restoration evidence privately.

Manual URLs after activation: `http://pixera.test/clients`, `http://pixera.test/clients?status=archived`, `http://pixera.test/clients?status=all`, and `http://pixera.test/clients/{actual-client-uuid}?section=leads` or `?section=activity`.

## Verification evidence

Full isolated suite: 575 Pest tests / 2,419 assertions; frontend suite: 135 tests. Production Vite build passed. Clients-specific backend coverage includes 35 tests, validation, idempotency, duplicate conflicts, tenant/permission denial, pagination, lifecycle, audit rollback, transactional conversion and public catalog behavior. Mounted frontend coverage includes selected-section requests, shared controls, stale responses, failed saves, duplicate confirmation, permission-based actions and lifecycle revisions.

In isolated SQLite HTTP measurements, directory queries stayed at six with both one and 201 clients; responses were 263 and 3,786 bytes respectively, bounded to 20 rows. These are functional query-count measurements, not PostgreSQL latency benchmarks. The profile, directory and Clients workspace are separate Vite chunks. The guarded PostgreSQL lock-contention regression is prepared but has not been run; it requires the existing dedicated `storix_testing` process guards, separately migrated schema and a committed synthetic agency. `PGSQL_TEST_APPROVED=no` remains preserved.

Authenticated live Clients navigation and empty drawer checks were subsequently completed, as recorded below. Synthetic browser evidence is explicitly labelled as a source preview and establishes no live database persistence or owner visual acceptance. PHPStan remains deferred. PowerShell security/export checks are unavailable without `pwsh`. No dependency changes, staging, commits, pushes or merges are authorized or performed.


## Approved local activation and preservation — 2026-12-07

The owner selected **Approve this local Clients activation** for the exact backup, restoration, migration, six administrator grants, flag and authenticated verification operations. Tool approval accepted each operation.

A new private backup in ignored restricted `storage/app/private/runtime-backups/clients-20261207-103905` includes PostgreSQL dump, private media, configuration, SHA-256 checksums and table fingerprints. Restoration into the new empty `pixera_clients_rehearsal_20261207103905` matched all 34 preexisting tables. The migration then passed on scratch before being applied to local `127.0.0.1:5432/pixera/public`. Its ledger entry and registered browser/API/conversion routes are verified.

The existing sole active initial administrator received exactly the six implemented permissions: `clients.view`, `clients.create`, `clients.update`, `clients.archive`, `clients.restore`, `clients.activity.view`. The existing explicit upgrade service recorded the grant. No import permission or employee-wide access was granted. Only `PIXERA_CLIENTS_ENABLED=true` changed in private configuration; all other content matched the backup. Configuration and route caches were absent, so no cache replacement was needed. Assets were rebuilt. No dependency or lockfile changed.

Twenty-eight original tables retained full row fingerprints, including users, agencies, memberships, roles, role assignments, invitations, Settings, lists, Leads and Workforce. Expected changes were limited to administrator permission links, the catalog, migration ledger, upgrade audit, cache and sessions. Backup checksums still match. Live client and lead counts remain zero. No synthetic business data was added to the owner's agency.

An isolated PostgreSQL scratch HTTP workflow passed canonical creation, optional data, retrieval, same-key retry, duplicate rejection, edit, stale-revision rejection, search, counts, existing-client Won conversion, repeated conversion, linked history, archive/restore, activity and stale-agency rejection. A synthetic verified administrator and all workflow records existed only inside one rolled-back scratch transaction. The dedicated guarded PostgreSQL concurrency suite remains unexecuted; scratch persistence evidence does not imply that concurrency suite passed.

After the owner manually signed in and selected the agency, actual Herd Chrome verification confirmed Sales → Clients opens `/clients`, Clients is selected with no Coming Soon badge, counts are authoritative zero values, New client opens the shared drawer, Cancel closes it, back/forward across Leads and Clients works, and direct `/clients` refresh works. Desktop 1440×950, tablet 1024×850 and mobile 390×844 screenshots were captured. No real agency mutations were performed. The application now retains query parameters when restoring a page or processing browser history, preserving client filters and profile sections.

The separate synthetic browser fixture completed create, search, profile, edit, archive, restore and duplicate-review flows using the real Vue compositions with in-memory responses. Reviewing its populated mobile screenshot exposed a grid minimum-width issue; a centralized CSS correction now keeps table scrolling within its accessible region. That fixture is source-level UI evidence, not authenticated Herd persistence evidence. The authenticated empty app and scratch HTTP tests do not establish live UI mutation, populated direct-profile refresh, live Lead conversion, live Activity Log interactions or multi-agency browser-switch acceptance. These remain explicit verification limits; full live workflow and owner visual acceptance are not claimed.

Actual screenshot files in the chat visualization directory: `clients-live-desktop.png`, `clients-live-tablet.png`, `clients-live-mobile.png`, `clients-live-new-drawer.png`. Synthetic-only screenshots: `clients-source-empty.png`, `clients-source-directory.png`, `clients-source-new-drawer.png`, `clients-source-edit-drawer.png`, `clients-source-profile.png`, `clients-source-duplicate-dialog.png`, `clients-source-mobile.png`.

Final automated results remain 575 isolated Pest tests / 2,419 assertions and 135 frontend tests, with production build, PHP syntax, Pint, Composer validation/platform requirements, zero Composer security advisories, exact 139-package lockfile agreement and whitespace checks passing. The latest Clients workspace chunk was approximately 11.24 kB (4.31 kB gzip); the shared Leads chunk was approximately 26.76 kB (8.68 kB gzip), including the reusable client picker. These are observed build sizes, not load-time benchmarks. Existing permanent instructions already enforce reusable Vue controls, central tokens, intended sidebar mounting and owner acceptance, so no duplicate instruction block was added.

### Files delivered

Backend additions: `Contracts/ClientCatalog.php`, `Contracts/ClientReads.php`, `Repositories/ClientRepository.php`, `Services/ClientDirectory.php`, `Services/ClientWrites.php`, `Services/ClientPermissions.php`, `Services/ConvertLeadToClient.php`, `Http/ClientAccess.php`, `Http/Requests/ClientRequest.php`, `Http/Resources/ClientResource.php`, `Http/Controllers/ClientController.php`, `Routes/clients-api.php`, `Routes/clients-web.php` under CRM; plus `config/clients.php` and the single new migration. Existing LeadWrites, LeadRepository and LeadResource now support canonical client links; the provider, permission catalog, browser/API registration and isolated test flags were extended.

Frontend additions: `ClientsWorkspace.vue`, `components/ClientForm.vue`, `ClientDirectory.vue`, `ClientProfile.vue`, `ClientPicker.vue` and `composables/useClientsWorkspace.js`. Existing App, identity transport/session, workspace navigation, central CSS and Leads conversion UI were connected. No second generic component library was created. Coverage lives in `tests/Feature/ClientsTest.php`, `tests/Frontend/clients.test.js` and the prepared guarded `tests/Feature/Postgres/ClientConcurrencyTest.php`.

### Completion categories

- **Implemented and activated:** core Clients source, local schema, permissions, flag, real sidebar mounting, independent CRUD/lifecycle APIs and transactional Leads integration.
- **Integration pending another module:** shared Excel Import infrastructure, Quotations, Events/Bookings, Finance, Galleries and client portal authorization.
- **Verification pending:** genuine live UI create/edit/conversion and populated profile acceptance; owner visual acceptance; guarded PostgreSQL concurrency execution. PowerShell checks are unavailable; PHPStan remains deferred.
- **Owner approval required:** any future synthetic records under the real agency, destructive recovery or production changes. Approved local activation itself is complete.


The final authenticated filter check confirmed `?status=archived&page=1` and the Archived filter remain selected after a full refresh. Clients directory/summary and Studio Settings read endpoints returned HTTP 200. A preliminary Crew compatibility probe used an unregistered `/api/v1/workforce/schedule` URL and returned 404; route inspection identified the supported `/api/v1/workforce/crew/schedule` endpoint for the final probe. This was a verification URL correction, with no Crew implementation change. Final PHP syntax validation covered 27 relevant files. PowerShell-dependent `scripts/check-source-security.ps1`, `scripts/test-source-export.ps1` and `scripts/export-source.ps1` were not executable because `pwsh` is absent.

The redundant final Crew HTTP probe could not finish because the restarted Chrome session again required sign-in. The owned verification browser was closed; no additional login was requested. Crew route registration and the full passing Workforce regression suite remain the applicable evidence. The earlier authenticated Clients screenshots and successful Clients/Studio reads remain valid; no HTTP 200 is claimed for that final Crew probe.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
