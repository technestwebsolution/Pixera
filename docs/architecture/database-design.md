# Pixera proposed PostgreSQL data design

> Latest owner reconciliation — 2026-11-28: M01 now proposes agency-defined role metadata, supported permission catalogue, scoped assignments/revocation and a protected administrator-continuity mechanism. Role tables, multiple assignments, inheritance/combination and protected capability representation are NOT approved schema decisions. All eligibility-changing operations must be designed against a common agency concurrency boundary. No migration is authorized. See the [current approval proposal](../development/foundation-approval.md). Richa's business direction is selected; Brijesh/joint approval and new safeguards are PENDING. Earlier differing proposals below are historical, not accepted rules.

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](../requirements/urs-addendum-v1.0.md) and [21-decision status register](../requirements/decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


## Key, ownership and type conventions

Candidate business primary keys are UUID, with non-null agency_id UUID on tenant-owned tables. Keep the existing global users.id bigint unless a separately approved migration changes it; references to users use matching bigint types. Public UUIDs do not replace authorization. This UUID/business-key choice is Proposed Q-21, not a source requirement or modification to current migrations.

Global technical account metadata may also be deliberately platform-owned under Q-18; bindings and business delivery records remain tenant-owned. Global identity uses the existing users as one Pixera login principal for staff and registered clients, plus deliberate platform assignments/catalogs. A client does not need agency membership. Every business client, employee, event, payment, media object, face record, notification, referral and projection is agency-owned. Membership links one global user to one agency; unique (agency_id,user_id). Agency membership roles/capabilities are reviewed under Q-04, with no third-party permission package assumed.

Use timestamptz for instants; retain the agency/event IANA timezone needed to interpret local booking/reminder dates (Q-06/Q-14). Store locale as validated en/gu/hi where appropriate; full UI localization remains undecided. Use exact bigint minor-unit money plus explicit currency (candidate maximum/range validated to avoid overflow), or the owner-approved exact numeric alternative under Q-07; never float. API serialization of large monetary integers as strings avoids JavaScript precision loss.

## Proposed entity catalogue

Each named table is a design candidate, not an instruction to create it. All tenant-owned tables have id, agency_id and timestamps unless their composite key or immutable-event purpose is stated. Fields listed are principal attributes, not a final exhaustive migration.

| Owner | Candidate entities | Principal fields / relationship / integrity |
| --- | --- | --- |
| M01 | agencies | name, activation state, timezone, default locale; platform lifecycle Q-03. No subscription/domain schema invented. |
| M01 | users; platform_assignments | Existing global login identity; separately granted platform capability with actor/audit references. No automatic cross-agency permission. |
| M01 | memberships; agency-defined role metadata; application-supported permission catalogue; scoped role assignments | Conceptual candidates: agency_id, user_id, active/revoked lifecycle; tenant role name/description, supported permission references and audited assignments/revocation. Exact tables, keys, role-combination/cardinality and protected active-Admin representation await Q-04 joint review; no final schema is selected. |
| M01 | agency_settings | Unique agency; bounded branding values, default communication locale and optional same-agency Media logo/watermark asset reference. Secrets are not branding fields. |
| M02 | clients | Agency-owned name/contact/address/preferred locale; no implicit login/access via contact match; explicit client_identity_links below; no global contact uniqueness assumption. |
| M02 | client_identity_links | agency_id, client_id, global user_id, proof/review reference, status/version and linked/revoked actor/time. Audited association only, not authorization. Exact proof/cardinality remains pending Q-05. |
| M02 | enquiries; enquiry_followups; public_forms | Agency/form key, client/contact/source, referral reference, follow-up instant/status and converted_event_id; conversion uniqueness/version. Public form routing key resolves only active configured agency. |
| M02 | referral_programs; referral_codes; referral_attributions; referral_rewards; referral_redemptions | Program/version, code/source, enquiry/event/client links and auditable reward/redemption facts; formula/eligibility/scope remain Q-16. No automatic finance mutation before approval. |
| M03 | event_types; events; event_functions | Stable tenant CRM client_id attribution (not a mutable contact/login identity), status, dates/timezone, venue/description, hold_until, version; functions reference same agency/event. Event/function type configurability Q-06. |
| M03 | event_assignments; event_status_history | Event/function, employee, assignment role/time; history actor/from/to/reason/instant. Parent event/function match enforced; status machine reviewed Q-06. |
| M04 | packages; package_versions; additional_services | Agency catalog, versioned name/description/service/price facts and currency; referenced historical versions retained. |
| M04 | quotations; quotation_lines | Event and historical tenant client_id, revision, selected package version, immutable descriptions/quantities/prices/service/currency/total snapshot, version and effective status. Historical booking prices never follow later catalog edits. |
| M04 | payments; payment_adjustments | Event/quote and original historical tenant client_id, amount_minor, currency, method, paid_at, recorded actor, idempotency key; proposed append-only correction facts instead of silent overwrites. Correction semantics Q-07; not a new double-entry-ledger requirement. |
| M04 | expense_categories; expenses; expense_receipts | Agency category, nullable event, amount/currency/incurred_at/history; receipt links only completed authorized Media objects. General expense allocation Q-07/Q-08. |
| M05 | employees | Agency profile/type, optional same-agency membership link, active/eligibility state; not every external employee is assumed a login until Q-04. |
| M05 | editing_tasks; task_assignments; task_reviews; task_history | Event/function or approved selection snapshot, employee, priority/deadline/status/version; review/revision actor/outcome/asset references, Q-09. |
| M06 | upload_intents; assets; asset_variants | Agency/uploader/context, opaque object key, expected/actual size/type/checksum, immutable final key or exact object version, lifecycle_generation/deletion_pending, completed/published processing state, original/variant relationship; no permanent public URL. |
| M06 | galleries; gallery_assets | Event and optional matching function, client access context, expiry/download/watermark policy; unique (agency_id,gallery_id,asset_id) plus explicit publication facts. |
| M06 | gallery_subjects; gallery_grants | Stable approved recipient/client identity within agency/gallery; grants reference that subject, plus agency/gallery/client context, cryptographic token hash, permissions, expiry, revoked_at and version. Return raw token only at creation/exchange where required; never log it. Retry delivery requires protected short-lived encrypted secret material/reference, not recovering a token from its hash. |
| M06 | client_resource_grants | agency_id, gallery_id, subject_id, user_id, optional verified client_identity_link reference, authorized sharing/link provenance, permissions/modes, expiry/revoked_at/version, issuer and evidence. Explicit persistent account access, not membership or an automatic consequence of a link. Exact source §7 link-provenance representation remains pending Q-05 joint clarification. |
| M06 | selection_allowance_owners; selection_sets; selection_items; selection_submissions | One allowance owner unique by (agency_id,gallery_id,subject_id), shared by all G/R grants/sets for that stable subject; configured policy/limit/version on owner. Sets carry matching owner FK and originating authorization; immutable submission snapshots, unique set/asset items and aggregate limit serialized on owner. Exact cardinality/quota/reopening remains Q-05/Q-09/Q-21 pending. |
| M07 | biometric_consents; temporary_selfies | Agency/gallery/subject plus authorization_kind (guest/account) and originating authorization_id, optional authenticated user reference, consent text/version/purpose/recorded/withdrawn times and approved retention/deletion deadline; encrypted/private object handle, no embedding in general logs. |
| M07 | face_index_generations; face_index_mappings | Agency/gallery/asset, provider/model/index version and opaque external face reference; candidate provider choice Q-10. No cross-gallery lookup index as a search shortcut. |
| M07 | face_search_jobs; face_search_matches; biometric_deletions | Consent/selfie/authorization kind+ID/subject/generation, processing state/idempotency/expiry; mapped candidate asset/score/version; bounded result TTL and retryable DB/object/provider deletion evidence. Threshold semantics Q-11. |
| M08 | channel_accounts; tenant_account_bindings; message_templates; template_translations | Explicit ownership_kind platform/agency, owning agency when applicable, authorized tenant_account_bindings, provider-account routing and secret reference (not plaintext credential), approved channel/template/version/locale and allowed variables. Shared account→agency is not a unique mapping: callback lookup requires the exact provider account plus trusted outbound attempt/operation correlation and authorized binding before tenant mutation. |
| M08 | notification_schedules; notification_intents; delivery_attempts; provider_events | Source/version/recipient/purpose/channel/occurrence, selected template/locale, due time/state, exact provider account/binding/version, trusted outbound operation/message correlation, provider request/event IDs, canonical event digest and sanitized status/errors; unique internal occurrence and provider/account/event keys. Outbox implementation detail Q-14. |
| M09 | report_projections; projection_checkpoints | Agency + report/source/version/time/currency facts, freshness and rebuild checkpoint. No authoritative shadow payment balances. |
| Shared infrastructure, steward M01 | audit_events; idempotency_records | Agency/actor/resource/action/correlation/outcome/redacted changes; purpose-scoped unique idempotency key plus request hash/result reference. Truly platform audit events carry explicit platform scope, not a tenant-null escape for business rows. |

Raw provider secrets remain environment/secret-store references, not exported data. Audit/log/deletion records cannot copy raw selfies, vectors, credentials or gallery tokens.

## Proposed relationships

Diagrams show principal relationships only. Composite tenant/parent constraints below are authoritative proposals; a simple line in an ER diagram is not permission for unscoped joins.

```mermaid
erDiagram
  USERS ||--o{ MEMBERSHIPS : has
  USERS ||--o{ CLIENT_IDENTITY_LINKS : verifies
  CLIENTS ||--o{ CLIENT_IDENTITY_LINKS : associates
  AGENCIES ||--o{ CLIENT_IDENTITY_LINKS : scopes
  AGENCIES ||--o{ MEMBERSHIPS : contains
  AGENCIES ||--o{ CLIENTS : owns
  CLIENTS ||--o{ EVENTS : books
  EVENTS ||--o{ EVENT_FUNCTIONS : contains
  EVENTS ||--o{ EVENT_ASSIGNMENTS : schedules
  EMPLOYEES ||--o{ EVENT_ASSIGNMENTS : receives
  AGENCIES ||--o{ EMPLOYEES : owns
  EVENTS ||--o{ QUOTATIONS : prices
  PACKAGE_VERSIONS ||--o{ QUOTATIONS : snapshots
  QUOTATIONS ||--o{ QUOTATION_LINES : contains
  EVENTS ||--o{ PAYMENTS : receives
  EVENTS |o--o{ EXPENSES : allocates
  EMPLOYEES ||--o{ TASK_ASSIGNMENTS : receives
  EDITING_TASKS ||--o{ TASK_ASSIGNMENTS : delegates
```

An editing task can be unassigned or have assignment/history rows under the final Q-09 rule; staff relationships go through task_assignments rather than a contradictory mandatory single-editor column. General expenses may have no event. All relationships remain same-agency except deliberate global user references.

```mermaid
erDiagram
  AGENCIES ||--o{ GALLERIES : owns
  EVENTS ||--o{ GALLERIES : organizes
  GALLERIES ||--o{ GALLERY_ASSETS : publishes
  ASSETS ||--o{ GALLERY_ASSETS : appears
  GALLERIES ||--o{ GALLERY_SUBJECTS : identifies
  GALLERY_SUBJECTS ||--o{ GALLERY_GRANTS : receives
  GALLERY_SUBJECTS ||--o{ CLIENT_RESOURCE_GRANTS : authorizes
  USERS ||--o{ CLIENT_RESOURCE_GRANTS : holds
  GALLERIES ||--o{ GALLERY_GRANTS : grants
  GALLERIES ||--o{ SELECTION_ALLOWANCE_OWNERS : scopes
  GALLERY_SUBJECTS ||--o| SELECTION_ALLOWANCE_OWNERS : owns
  SELECTION_ALLOWANCE_OWNERS ||--o{ SELECTION_SETS : serializes
  SELECTION_SETS ||--o{ SELECTION_ITEMS : contains
  GALLERY_ASSETS ||--o{ SELECTION_ITEMS : limits
  GALLERY_GRANTS |o--o{ BIOMETRIC_CONSENTS : originates
  CLIENT_RESOURCE_GRANTS |o--o{ BIOMETRIC_CONSENTS : originates
  BIOMETRIC_CONSENTS ||--o{ TEMPORARY_SELFIES : permits
  TEMPORARY_SELFIES ||--o{ FACE_SEARCH_JOBS : inputs
  FACE_SEARCH_JOBS ||--o{ FACE_SEARCH_MATCHES : returns
  GALLERY_ASSETS ||--o{ FACE_SEARCH_MATCHES : resolves
```

For each biometric consent, the two optional authorization origins are exclusive: exactly one guest grant or account resource grant is required, enforced by the proposed exactly-one CHECK and scoped FKs below. The ER diagram does not require a registered client to possess a guest grant.

## Tenant-safe constraints and ownership checks

Propose unique (agency_id,id) on referenced tenant entities so composite foreign keys can enforce the scope. Examples:

- events(agency_id,client_id) → clients(agency_id,id).
- event_functions unique (agency_id,event_id,id); event_assignments with function reference → that exact agency/event/function tuple. A merely same-agency foreign function is still invalid.
- galleries with optional function enforce the same agency/event/function tuple; galleries/event reference also includes agency.
- gallery_assets unique (agency_id,gallery_id,asset_id) plus tenant asset/gallery foreign keys. selection_items and face match mappings reference authorized gallery-asset tuples; same-agency different-gallery assets are invalid.
- selection_allowance_owners unique (agency_id,gallery_id,subject_id), plus unique (agency_id,gallery_id,subject_id,id) for scoped references; owner → gallery_subjects exact agency/gallery/subject FK. selection_sets(agency_id,gallery_id,subject_id,allowance_owner_id) → that owner tuple; item/submission references include the matching set, agency and gallery. Both guest and account grants resolve the same subject/owner; storing owner_id on a grant additionally requires that composite FK. Application authorization still checks origin/grant/consent/publication/expiry.
- employee membership, task assignment, receipt asset, referral client/event and quote/payment references use matching composite keys. Global user references do not by themselves prove active agency membership.
- For an optional function, retain the required (agency_id,event_id) FK and a separate scoped (agency_id,event_id,function_id) FK; function_id may be null, but agency_id/event_id remain mandatory. For optional references with several optional identifier components, require all those optional components present or all absent. Never make the tenant key nullable merely to satisfy an optional relationship.
- Membership unique (agency_id,user_id); grant token hash unique; selection item unique (agency_id,selection_set_id,asset_id); payment/idempotency keys scoped by agency/actor/operation; notification occurrence scoped to agency/source/purpose, and callback event deduplication unique by (provider,exact_provider_account_id,provider_event_id), independent of any inbound tenant claim. Outbound message/request correlation is unique within provider/account and binds one tenant-owned attempt plus its exact authorized binding.

PostgreSQL referenced FK columns need an appropriate unique/primary key; a CHECK constraint is not a cross-table integrity mechanism. See [PostgreSQL 17 constraint documentation](https://www.postgresql.org/docs/17/ddl-constraints.html). This is database design, not executed DDL.

## Financial integrity, transactions and concurrency

Exact money values have explicit currency and approved bounds, no binary floating point. Percentage/basis-point reward fields and calculation bases are provisional Q-07/Q-16. Reject currency mismatches; no exchange-rate conversion or payment gateway is assumed. Aggregate sums may exceed individual field ranges, so validate aggregate arithmetic/serialization and use exact widened numeric aggregation where needed.

A quote snapshot records historical package/service facts. Payment history/corrections and expense changes retain actor/time/reason; corrections do not rewrite immutable original facts. Received/pending/profit definitions are the proposed WF-05 rules until approved, including overpayment/cancelled-event/general-expense handling. Do not enforce an unapproved “pending must never be negative” business rule in a CHECK.

Owner Actions start short transactions, validate current versions, use row locks/unique keys for competing payment, conversion, scheduling and selection operations, and commit audit/idempotency/outbox facts with business changes. A failure rolls back local facts; storage/provider calls occur afterward with retryable state. Selection max_count is an aggregate invariant: atomically create/resolve the uniquely scoped allowance owner and lock it before any set creation, count/check or write; set locks alone cannot serialize concurrent first use or multiple sets. A cross-row CHECK is not enough. Concurrent staff overlap needs approved interval/conflict semantics; a PostgreSQL exclusion constraint is only a candidate after Q-06, not assumed installed extensions.

## Proposed historical client attribution — FA-005

A tenant CRM client reference is a stable business identity independent of mutable name/contact fields, global login and client_identity_links. Event, quotation/revision, payment/adjustment, gallery/subject, selection submission and interaction/delivery-history facts retain the exact originating agency/client reference. A report or client-history query must read these authoritative references and retained snapshots, not reattribute old facts by joining through the event's current client, an email/phone match or the currently linked user.

Proposed constraints: clients unique (agency_id,id); events unique (agency_id,id,client_id); quotations and payments retain historical_client_id and matching event/client tuple FKs while reassignment is denied. Payments also match quotation/event/client/currency where applicable. Gallery/subject, selection snapshots and interaction facts carry a same-agency historical client FK and the matching event/gallery/subject attribution tuple where applicable, with referenced unique keys on the corresponding parents. A gallery_subjects tuple may reference a stable recipient within that CRM client; recipient cardinality remains Q-05/Q-09 pending. Unassociated intake interactions may retain explicit unassigned provenance rather than invent a client; once attributed, no silent rewrite. Null optional references cannot bypass mandatory tenant/parent constraints.

Client archival, linking/unlinking and contact edits preserve those references; restrictive history references prohibit destructive cascades. Snapshot names/contact facts only where required by approved historical/privacy policy, with redaction/retention under Q-12. Identity linking proves an association, never ownership transfer, allowance reset or history merge.

Until Q-06/Q-07 approve a reassignment/financial-history rule, deny implicit event-client reassignment through PATCH, conversion retry, client merge or identity linking, including a same-agency different client. No new transfer endpoint is proposed. The unresolved choice is freezing association versus an explicit audited transfer preserving original attribution. If transfer is later authorized, versioned attribution/transfer facts, effective-time rules, revised composite constraints and original/current reporting views need coordinated M02/M03/M04/M06/M08/M09 review under Q-08 before schema/API changes; never overwrite old financial/gallery/selection/interaction ownership. These constraints are proposals for the denied-transfer baseline, not executed DDL or a final transfer policy.

## Proposed shared selection allowance invariant — FA-006

For the approved stable subject scope, one selection_allowance_owners row is the common serialization and allowance authority for all guest G grants, registered R grants, replacement links and selection sets. Its unique (agency_id,gallery_id,subject_id) key prevents parallel independent allowances; a new login, grant or set never creates additional entitlement. Q-05/Q-09/Q-21 must still approve subject/cardinality and how selections across any permitted sets consume a common allowance; no quota number or per-recipient business rule is selected.

On first use, within one owner Action transaction, insert-or-resolve the uniquely keyed owner and handle a uniqueness race by reloading that same row; lock it before creating/resolving a set. Never lock a nonexistent set and then create an independent owner. With the owner locked, reauthorize the exact G/R context, lock/version affected sets in stable order, validate current published/mode-eligible assets, calculate aggregate consumption under the approved rule, enforce the configured limit and commit set/items/submission/version/audit/idempotency together. All later mutations, submission, approved reopening or allowance-policy changes serialize on that same owner; rollback leaves no partial consumption. Replacement grants cannot reset it.

Planned races include simultaneous guest/account first use, duplicate link exchange/replacement, separate sets and concurrent submission/reopening. Assert one owner and no excess aggregate entitlement; FK tests reject same-gallery different-subject and foreign owner/set links. These are planned PostgreSQL/feature cases, not executed evidence. Q-09 reopening and quota semantics remain disabled/pending until approved.

## Additional proposed integrity and privacy invariants

A same-agency relationship alone is insufficient: payment quotations must belong to the payment's event and currency; task selection snapshots must match the task's event/function; grants bind the approved gallery recipient/subject. Enforce matching composite parent keys where representable, backed by owner validation for policy-dependent relations. Q-07 must define the event's effective quotation/version pointer and currency before pending balances are implemented; keep old quotation snapshots and distinguish this internal pricing choice from future online quotation acceptance.

Consent, selfie, search/result and selection references include agency, gallery and stable subject; private biometric operations also bind the originating grant. Another subject in the same gallery cannot read or withdraw them. Replacement links do not reset a subject's selection allowance. Cross-grant access to previous private state and retained selections after biometric deletion need Q-05/Q-09/Q-12 decisions; default deny unresolved access.

Completed assets use an immutable final object key or exact validated version/checksum. An outstanding staging upload capability cannot overwrite accepted receipt/photo/task bytes. Deletion increments a lifecycle generation and records in-flight jobs/provider attempts/object versions; stale completions cannot publish or resurrect data. Cleanup must account for late objects/provider artifacts and outstanding capabilities before recording completion. A verified privacy-request route after grant expiry is an unresolved Q-12 process, not a reason to require an active grant for system cleanup.

Membership/role changes serialize on the agency and preserve its last eligible active Agency Admin; global user deactivation locks all affected agencies in stable order. Archive exceptions need Q-03/Q-04 approval. If Q-06 requires staff-overlap prevention, lock the common employee/calendar through the Workforce public contract in the owner transaction; locking two different event rows does not prevent a concurrent double assignment. Approved interval semantics may alternatively support a reviewed PostgreSQL exclusion design.

## Index proposal and query cost

Start with query-driven B-tree indexes: memberships(user_id,agency_id,active), events(agency_id,start_at,status,id), event_assignments(agency_id,employee_id,event_id), enquiries(agency_id,followup_at,status,id), payments/expenses(agency_id,event_id,paid_at or incurred_at,id), tasks(agency_id,assigned/status,deadline,id), gallery_assets(agency_id,gallery_id,published,id), schedules(agency_id,due_at,state,id), audit(agency_id,occurred_at,id) and projections(agency_id,report_kind,period,id). Refine field layouts to the final entities/queries; the slash/“or” descriptions are index intent, not literal SQL.

Explicitly index referencing FK columns when needed; PostgreSQL does not automatically create every child-side FK index. Token-hash/provider-event lookups get dedicated unique indexes with bounded resolution. Paginate deterministically and bound filters/ranges; measure plans with EXPLAIN on representative isolated PostgreSQL data after approval, not an unverified development database. Reporting projections may need partitioning/summary indexes later only if measured volumes justify them.

## Phase 0.4.11 conceptual data-model delta

Previously a CRM client had only an optional user_id and gallery access centered on guest grants. The reconciliation proposes reusing global users for one client identity across agencies, explicit tenant-owned client_identity_links and client_resource_grants, and stable gallery_subjects independent of login sessions and replacement guest tokens. No table or migration is created.

Registration creates identity only. Links associate a principal with an agency-owned CRM client after reviewed proof; resource grants independently authorize a gallery/subject. Scoped foreign keys include agency, gallery, subject and, where a link is referenced, the exact client/user tuple. Another user's link, another gallery's subject or another tenant's client is invalid. Recipient/household cardinality remains provisional; cross-person merging is denied.

The proposed common GalleryAccessContext carries authorization_kind guest/account, authorization_id, agency_id, gallery_id, subject_id, permissions/modes, lifecycle/version and user_id where authenticated. For stored provenance, a polymorphic ID alone is insufficient: propose separate nullable guest_grant_id/account_resource_grant_id with exactly-one CHECK plus matching scoped FKs, or an equivalently reviewed common authorization parent. Representation remains Q-05/Q-21 Proposed.

Both paths honor publication, gallery expiry, download/watermark permissions and their own expiry/revocation. Persistent access survives session restart only while an explicit account grant stays valid. Guest-token revocation does not silently create/revive an account grant; account issuance and dependency/cascade rules need approval. Ambiguous dependent rights fail closed. Approved unlink/account suspension blocks dependent access, caches and jobs without reassigning historical owner/audit facts.

Selections retain stable subject ownership and allowance across login/linking/replacement grants; no implicit merge of searches, consent or another subject's set. Biometric state retains originating authorization and approved consent; linking never transfers history automatically. Purpose-limited cleanup continues after access ends.

**ADR-004 gate:** its unchanged literal wording resolves authenticated tenant requests through memberships. Registered-client resource access without membership needs Q-05/Q-21 joint-owner/Development Lead review and a separately authorized controlled ADR clarification/revision before implementation. This proposal cannot silently override it.

## Retention, deletion and schema evolution

Gallery expiry revokes access, not originals. Facial/selfie retention and provider deletion are separate approved classes; backups/audit metadata have their own policy. Default to restrictive deletes for agencies/events with financial/history references. A logical archive/soft-delete strategy is a Q-07/Q-12 proposal, not permission to retain/delete every category forever or silently cascade financial/media history.

Do not cascade-delete originals, payments, consent evidence or audit facts merely because a parent is hidden. Approved deletion plans require dependency inventory, retention/legal review, provider/object cleanup, backup restore handling and completion evidence. Versioned schema/contract changes need staged backfills/reconciliation and rollback/forward-fix planning; no dropping populated history to “uninstall” a module.

The existing skeleton migrations and private testing database are unchanged. Live PostgreSQL verification remains deferred and APPROVED=no. These entity/constraint/index proposals are not validated migration SQL or production schema approval.

## Proposed asynchronous records — FA-008

Each owning module retains durable operation/status, scoped request hash/idempotency, lifecycle/version, correlation, timestamps, sanitized error and result references for its existing async flows; an owner-local representation may reuse technical infrastructure without adding a module. Commit operation and dispatch intent with local facts; workers update retry/terminal evidence idempotently. Registration, intake and privacy receipt proofs are purpose-bound protected references, never resource grants. Post-expiry privacy request verification/retention/recovery is Q-12 pending. See the [API async contract](api-standards.md#proposed-asynchronous-acceptance-and-completion-protocol); no generic business import/export schema or endpoint is authorized.
