# Quotations

Future payment recording and gateway work must follow the [provider-independent Finance architecture](payments-provider-architecture.md). Razorpay is selected for a separately authorized future integration; quotation instalments remain commercial schedules rather than recorded payments.

## Scope and authority

Implemented and locally activated on `richa`, starting at `cd90d06306bec11b1f250e168c9aa9a77a494476`, preserving all existing uncommitted Crew, Settings, Leads and Clients changes. The supplied written layouts authorize the design. Finance owns quotation commercial snapshots under the existing module catalogue; CRM remains the only client/lead authority. No receipt, payment, booking, tax invoice, revenue or public client signature is created.

Herd's `Sites/pixera` symlink resolves to this checkout. Before activation, the verified target was `127.0.0.1:5432/pixera/public`; the existing Clients and Leads tables and one active initial administrator were present, with zero leads and no Finance quotation migration. Following the owner's explicit Quotations activation approval, the local additive migration was applied, exactly the nine listed quotation capabilities were granted to the existing initial administrator, and only `PIXERA_QUOTATIONS_ENABLED=true` plus `PIXERA_QUOTATIONS_NODE` (the installed Herd Node executable) were added to local configuration. No credentials or APP_KEY were changed. `PGSQL_TEST_APPROVED=no` remains in force. The actual authenticated Herd browser was verified after owner sign-in.

## Source architecture

`QuotationReads` binds to `QuotationRepository` for tenant-scoped listing, summary and saved views. `QuotationAccess` serializes mutations on the existing agency lock, rechecks current server capabilities and writes safe business/security audit. `QuotationWrites` owns drafts, numbering, snapshots and explicit lifecycle. `QuotationCalculator` owns all authoritative arithmetic; `QuotationMoney` formats exact integer values. `QuotationTemplates` versions reusable definitions. `QuotationDocuments` owns immutable private files, inspection and property mapping; `QuotationPdf` invokes bounded installed local tools.

CRM's public `ClientCatalog` and `LeadReads` supply canonical contacts. `QuotationContacts` checks CRM capabilities, resolves same-agency relationships and uses the existing `LeadWrites` transition when explicitly requested during actual issuance. Identity's public `QuotationBranding` provides scoped studio assets and selected configured-list pages. `AcceptedQuotation` exposes a current accepted immutable commercial snapshot to Events/Finance consumers; those modules must independently authorize their own operations.

## Persistence

The single additive migration is `2026_12_07_105927_create_finance_quotation_tables.php`:

- `finance_quote_sequences`: agency/year counter protected by the agency lock. Unique quotation numbers never use count-plus-one.
- `finance_quotations`: UUID/agency ownership, canonical nullable client/lead references with composite tenant foreign keys, unique number and idempotency key, editable definition/totals JSON, integer grand total, concurrency token, status, issued version and archive metadata.
- `finance_quote_revisions`: immutable JSON snapshots and private generated-file references, unique quotation/version, actor and issue time.
- `finance_quote_documents`: private original/generated/blank-template references, MIME PDF policy, safe filename, byte/page counts, checksum, inspection and actor/time. Storage paths are never returned by APIs.
- `finance_quote_templates` and `finance_quote_template_versions`: agency-owned native/mapped defaults, immutable content versions, concurrency and archive state. A partial unique index permits only one active default per template category.
- `finance_quote_events`: bounded relevant business history with actor snapshots and safe event metadata; existing agency Activity Log receives the corresponding events transactionally.

No preexisting migration or unrelated record is replaced. Destructive rollback refuses unattended execution. All JSON input is bounded and validated with explicit nested key allow-lists.

## Arithmetic and display

Money uses integer minor units; JPY uses whole units, other supported currencies two decimal places. Quantity supports three fractional digits; percentages two. Nonnegative decimal strings are parsed exactly. Authoritative calculations never accept browser totals or use binary floating point.

1. Package subtotal is the package amount; individual subtotal is the sum of quantity × rate, rounded half up per line.
2. Fixed or percentage discount applies to the subtotal and cannot exceed it.
3. Exclusive tax is rounded half up on the discounted subtotal. Inclusive tax is rounded half up as `discounted × rate / (100 + rate)` and is already included in the total.
4. Explicit tax defaults to zero; no GST registration, rate or number is invented. No canonical agency tax configuration currently exists.
5. Percentage schedules must total exactly 100% for issuance; fixed schedules must equal the grand total. Drafts may remain incomplete. Rounded percentage residuals normally go to the final instalment; if that would be negative, earlier rounded allocations are reduced in reverse order until every allocation is nonnegative and the exact total is retained.

The supported grand-total bound is 99,999,999,999 minor units. Integer intermediates stay within 64-bit bounds. INR grouping and Indian amount-in-words use exact integer logic. Separate currencies remain separate in summaries, including large aggregate displays. Shared fixtures in `tests/Fixtures/quotation-pricing.json` exercise PHP and Vue BigInt calculations. Only the selected pricing mode contributes; switching modes retains package/line values.

## Lifecycle and CRM integration

Drafts are editable with `expected_revision`. Sent issuance validates the schedule, freezes contact/studio/branding/totals/services/terms and generates the final private PDF inside the same transaction. It creates an immutable issued version. Subsequent edits require an explicit new draft revision; earlier snapshots/files remain unchanged. Manual acceptance/decline identifies the exact latest unexpired Sent version and records the studio actor, never a client signature. Expiry derives from agency-local dates: Sent quotations with validity before today are effectively Expired. Draft and unexpired Sent rows count as open only while validity is null or not past. Draft archival preserves all history; duplication gets a new UUID and number.

Creating from a Lead prefills supported event/estimate information and retains the estimate's currency; it does not convert the lead or move it to Quoted. A canonical linked Client is reused when present. Explicit issuance can move the linked Lead to Quoted through its existing permission/revision/transition service. Closed leads are not silently reopened. After acceptance, the existing Lead-to-Client workflow remains the conversion authority; an explicit audited link action attaches that converted canonical client without rewriting the issued document. No second conversion system exists.

Clients profiles load quotations only when that section is selected and authorized. They show number, title, date, value and status and offer Create quotation for this client. Contact edits or archival do not alter issued snapshots.

## API and browser integration

Browser routes: `/quotations`, `/quotations/new`, `/quotations/import`, `/quotations/{uuid}`, `/quotations/{uuid}/edit`, `/quotations/templates`, `/quotations/templates/new`, `/quotations/templates/{uuid}/edit`.

All browser pages require authentication and a currently eligible selected agency. Enabled creation/edit/import/template pages require their specific capability. When Quotations is off, protected browser shells render truthful availability state and make no Finance API requests. Operational APIs remain disabled. Sales → Quotations targets `/quotations`; the workspace lazy-loads actual mounted Vue pages and retains query parameters across refresh/history. The existing identity bootstrap is reused.

API prefix `/api/v1/quotations`:

| Method | Path | Contract |
| --- | --- | --- |
| GET | `/`, `/summary` | Paginated directory, bounded search/filter/sort, separate-currency summaries |
| GET | `/options` | Current studio defaults and actual PDF/integration availability |
| GET | `/prefill` | Authorized canonical client/lead snapshots |
| GET | `/catalog` | Selected crew-role/deliverable list page only |
| POST | `/calculate` | Validated authoritative draft arithmetic |
| POST | `/` | Idempotent new draft |
| GET/PATCH | `/{quotation}` | Saved view or revision-protected draft update |
| POST | `/{quotation}/duplicate` | New draft/number with idempotency key |
| POST | `/{quotation}/transition` | Issue, decision, revision, cancel, archive/restore or converted-client link |
| GET | `/{quotation}/pdf` | Authorized draft generation or immutable issued-version PDF |
| GET/POST | `/templates` | Paginated templates or validated creation |
| GET/PATCH | `/templates/{template}` | Template view/update |
| POST | `/templates/{template}/action` | Duplicate/default/archive/restore |
| GET | `/templates/{template}/pdf` | Actual private saved-template PDF preview |
| POST | `/imports` | Validated local PDF ingestion and synchronous bounded inspection |
| GET | `/documents/{document}` | Authorized source inspection and review data |
| GET | `/documents/{document}/preview` | One rasterized source page |
| GET | `/documents/{document}/original` | Private original attachment download |

Session/Sanctum, CSRF, captured `X-Pixera-Agency` headers and fresh capabilities apply. Stale context/revision returns 409, invalid data 422, permission denial 403 and foreign references 404. Responses project explicit fields. Originals download as attachments; generated PDFs have private/no-store, MIME, nosniff and restrictive content headers.

## PDF runtime and security

No Composer/npm/Python PDF dependency was added. Installed local tools are Swift 6.4.2, Apple PDFKit/AppKit/CoreGraphics, Chrome 158.0.8127.108 and Herd Node. The worker source is `scripts/quotations-pdf.swift`; its compiled local executable is private/ignored. Native rendering is `scripts/quotations-render.mjs`, using Chrome's actual print-to-PDF API with scripts disabled, remote/file URL requests blocked, escaped Blade HTML and private controlled data images. PDFs use A4, readable system fonts with Unicode/rupee support, automatic breaks, repeated table headings, page numbers and draft watermark for native and mapped drafts. Issued files are retained unchanged.

This is an explicitly local macOS implementation. It is unavailable on hosts without the installed worker/Chrome/Node; it is not a portable Linux deployment claim. The application returns a truthful runtime error there. No Apple framework, SDK or Chrome distribution is vendored. Tool APIs were checked against [Apple PDFKit](https://developer.apple.com/documentation/pdfkit), [encrypted-document behavior](https://developer.apple.com/documentation/pdfkit/pdfdocument/isencrypted?language=objc), [Chrome printToPDF](https://chromedevtools.github.io/devtools-protocol/tot/Page/#method-printToPDF) and the [Xcode/SDK agreement](https://www.apple.com/legal/sla/docs/xcode.pdf). Redistribution or production platform licensing is not established by this local implementation.

The parsing worker uses a deny-default macOS sandbox: agency document directory reads and exact output-file writes, installed system frameworks and binary reads, operating-system metadata, and no network. Startup also needs a literal `/` directory-listing rule. Automatic approval initially rejected that rule as potentially broad; the owner expressly approved only the bounded literal-directory rule. A synthetic regression verifies that unrelated file contents remain denied. No recursive root-file access was granted. Subprocesses use fixed argument arrays, bounded validated input, timeouts, CPU/output limits and a total raster-pixel budget. No shell command contains uploaded filenames or extracted text.

Input PDF type, 10 MB upload size and 30-page limits are enforced. Encrypted PDFs, signatures, XFA, malformed pages, unsupported dimensions, embedded actions/files and active annotations are rejected; compressed catalog/page/annotation action dictionaries are inspected as well as conservative raw markers. Temporary raster previews are deleted after response; generation failures and database rollback remove new output files. No private document is sent to external OCR, AI or Drive services. Heavy work is synchronous and bounded in this local release; background generation is not claimed.

### Import modes and supported editing

A. Local text/form extraction supplies page-referenced uncertain suggestions and full bounded text for manual review. Missing fields remain empty. The reviewer selects/creates the canonical Client and corrects native fields before saving. Extracted money never overrides backend arithmetic. Scanned documents expose manual entry/mapping without pretending OCR occurred.

B. The reusable field mapper supports pages, normalized top-left coordinates, rotated page transforms, drag/move/resize, keyboard numeric controls, property selection, alignment, fonts/sizes/colors, multiline and bounded fit text. AcroForm text widgets expose their names/current values/regions for mapping. Generated copies use a flattened background: selected source pixels are erased before the new background image is embedded, and replacement text is then drawn. The original source's objects, form tree and metadata are not copied into that output. Output forms are deliberately static, not interactive. White backing regions may affect complex/nonwhite designs; the user must choose appropriate blank templates or native rebuilding where unsuitable.

Financial mappings resolve only to authoritative totals/instalments. Overflow fails generation. Review checkboxes are mandatory before mapped/attachment issuance; unmapped visible information and image-embedded amounts cannot all be detected automatically. Private originals remain unchanged. Reusable PDF templates get a separately flattened blank background and cleared custom field values; reviewers must remove any visible previous-client details outside the designated regions. Unsupported signatures are never represented as valid on modified output.

C. The original PDF can remain an immutable attachment to the reviewed structured record. Metadata edits do not modify that attachment or guarantee its visible amounts match; explicit final financial/privacy review is required before issuance. The original attachment itself is not restyled or given a draft watermark.

Google Drive is genuinely unavailable in the current Settings implementation. The option links to Settings → Google Drive; no OAuth system or arbitrary URL downloader was added. Local import works independently. Receipts explicitly await Payments. External OCR, public sharing/acceptance, Events and Finance transactions remained gated in that original delivery scope; the current [Events activation record](projects-bookings-module.md) supersedes the Events status.

## Vue architecture and loading

`QuotationsWorkspace` composes the directory, editor, import review, final PDF view and template actions. Focused components own client/event, services, pricing, repeatable deliverables/instalments/terms, studio branding, native preview and PDF mappings. `useQuotationsWorkspace` owns scoped request state, cancellation/generation guards, idempotency keys, debounce and unsaved changes. `pricing.js` provides tested BigInt estimates; saved totals remain backend authority.

Canonical buttons, inputs, selects, cards, drawers, request feedback, status, pagination and links are reused. New generic components are `UiRepeatableFields`, `UiDocumentPreview`, `UiFileUpload` and lazy `UiPdfFieldMapper`; there is no additional component library. The same ClientForm/ClientPicker serve canonical selection and explicit creation. Application chrome uses centralized monochrome tokens. Approved client-facing document branding is separate.

The listing makes two initial Finance requests. Saved details fetch their view only. Editor defaults and relevant record/prefill/source data load as needed; configured crew/deliverable options load only on the selected editor section. Client search is paginated. Mapper and source raster resources are lazy; only the selected PDF page is fetched and object URLs are revoked. PDF generation never runs on each keystroke. The reactive preview labels its pagination as approximate and exposes an explicit final generated PDF review.

## Completed local activation and recovery record

The owner explicitly approved the following bounded local operations, which are complete:

1. A fresh private backup is retained at `storage/app/private/runtime-backups/quotations-20261207-121517` with database, media and configuration checksums. It was restored into empty scratch database `pixera_quotations_rehearsal_20261207121518`; all 36 preexisting table fingerprints matched. The media rehearsal verified all four media data-file fingerprints; seven AppleDouble metadata entries were recorded separately.
2. The migration was rehearsed on scratch and applied to the reverified `127.0.0.1:5432/pixera/public` target: `2026_12_07_105927_create_finance_quotation_tables.php` only.
3. Exactly these nine permissions were granted to the existing initial administrator: `quotations.view`, `quotations.create`, `quotations.update`, `quotations.lifecycle`, `quotations.pdf`, `quotations.import`, `quotations.templates`, `quotations.archive`, `quotations.decide`.
4. Only the Quotations enable flag and installed Node path were added to `.env`; no APP_KEY, credentials, SMTP, unrelated flags or `PGSQL_TEST_APPROVED` values were changed. No live quotation/client records were created.
5. Assets were rebuilt and the actual authenticated Herd sidebar, listing, editor, templates, import, refresh/history and responsive layouts were checked. Read-only APIs for Quotations, Clients, Leads, Settings and Crew returned HTTP 200. Preservation evidence records 31 unchanged preexisting tables and five expected changed tables (permission catalog/assignments, identity audit, migration ledger and sessions); checksums matched, and quotation/template/document/revision counts remain zero. CRM client/lead/activity counts also remain zero.

Recovery begins by disabling Quotations and preserving data/audit/files. Prefer reviewed forward fixes. Do not run destructive rollback, restore a live database or remove historical documents without separate authorization. Retain the verified private backup and reconcile later writes before any proposed restoration.

## Verification evidence and limits

Current verification: the full isolated suite passed 621 Pest tests / 2,743 assertions, including 46 Quotation tests / 324 assertions; the frontend suite passed 152 tests. Production Vite build, PHP syntax checks, Pint, Composer validation, Composer platform requirements and exact lockfile comparison (139 packages, zero version mismatches) pass. The complete Pest run required the worker's normal deny-by-default PDF sandbox to be launched outside the outer command sandbox; without that, local PDF cases returned environment-related errors, while the focused and complete reruns pass. Composer audit with network disabled reports no cached advisories but Packagist was unreachable, so a current online advisory result is not claimed. Saved-template PDF generation and scoped catalog coverage passed in the isolated suite.

The isolated SQLite listing measurements were nine queries for both one and 201 quotations; responses were 526 and 9,181 bytes with at most twenty rows. These are query-count measurements, not PostgreSQL latency benchmarks. Financial fixtures are shared across PHP and Vue. PDF fixtures cover text/multipage, fillable fields, scanned images, rotation, active content, encryption, signatures and malformed input. Mapped output tests check for absent old extracted text/raw tokens and unchanged original checksums; visual page review complements those tests.

The synthetic mounted browser fixture completed new draft, package/line switching, services, deliverables, instalments, terms, reactive preview, saved details, generated-PDF viewing, template creation, import review and mapping. It captured twelve named source screenshots, including mobile at exactly 390px document width. Those screenshots are synthetic UI evidence, not actual authenticated Herd mutation evidence. Native synthetic generated PDF pages were rasterized and inspected for totals, rupee glyphs, clipping and layout.

Authenticated local operational verification is complete after owner sign-in. A final read-only Laravel ledger query confirms the quotation migration is `Ran` in batch 4. Manual URLs: [Quotations](http://pixera.test/quotations), [new quotation](http://pixera.test/quotations/new), [PDF import](http://pixera.test/quotations/import), [templates](http://pixera.test/quotations/templates), and [new template](http://pixera.test/quotations/templates/new). Existing-quotation and template-edit routes require actual UUIDs. Live screenshots: [listing](</Users/etenapplestores/.codex/visualizations/2026/12/05/01a245ea-8e9e-74b0-b735-f16bcc885866/quotations-live-listing.png>), [editor](</Users/etenapplestores/.codex/visualizations/2026/12/05/01a245ea-8e9e-74b0-b735-f16bcc885866/quotations-live-new-editor.png>), [templates](</Users/etenapplestores/.codex/visualizations/2026/12/05/01a245ea-8e9e-74b0-b735-f16bcc885866/quotations-live-templates.png>), [PDF import](</Users/etenapplestores/.codex/visualizations/2026/12/05/01a245ea-8e9e-74b0-b735-f16bcc885866/quotations-live-pdf-import.png>), [tablet editor](</Users/etenapplestores/.codex/visualizations/2026/12/05/01a245ea-8e9e-74b0-b735-f16bcc885866/quotations-live-tablet-editor.png>) and [mobile editor](</Users/etenapplestores/.codex/visualizations/2026/12/05/01a245ea-8e9e-74b0-b735-f16bcc885866/quotations-live-mobile-editor.png>). The authenticated session showed empty real records; no synthetic quotation/client was added to the live agency. Guarded PostgreSQL concurrency verification is not claimed; `PGSQL_TEST_APPROVED=no` stays preserved. PHPStan remains deferred. PowerShell source-security/export scripts are unavailable without `pwsh`. No dependency lockfile, staging, commit, push or merge change is authorized.

Additional routes in the authenticated local app: `http://pixera.test/quotations/{actual-uuid}`, `/quotations/{actual-uuid}/edit` and `/quotations/templates/{actual-uuid}/edit`. No actual quotation or template UUID exists yet because live business records remain empty.


### Final source checkpoint

The PDF sandbox was tightened further: unused private system-data exceptions were removed, originals are read-only to the worker, and only the exact generated output file is writable. The owner-approved root rule remains literal-directory-only. Contact search/list labels now use quotation-owned snapshots rather than querying CRM tables across the domain boundary. Issuance refreshes and freezes the current authorized contact. Native/mapped drafts are marked DRAFT; original-attachment mode remains explicitly unmodified.

The supported local platform passed actual native PDF generation, extraction and raster review. Shared financial fixtures include last-instalment nonnegativity and exact large-aggregate display. All 139 installed Composer packages match the lockfile and platform requirements pass. Composer validation passes. A current Composer security audit remains blocked by unavailable Packagist DNS/network. PowerShell remains unavailable; PHPStan stays deferred. The approved local migration, grants and flag are active; no quotation or client business records were added.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
