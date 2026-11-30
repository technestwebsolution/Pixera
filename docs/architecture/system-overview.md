# Pixera proposed system architecture

> Latest owner reconciliation — 2026-11-28: Current owner direction is member-first authentication, custom agency roles, full audited target-agency Super Admin management and parallel cross-reviewed packages. Distinguish ordinary membership context from the proposed platform-administration origin; the latter requires ADR reconciliation. Future client/guest capabilities and neutral face benchmarking remain preserved but outside initial implementation. See the [current approval proposal](../development/foundation-approval.md). Richa's business direction is selected; Brijesh/joint approval and new safeguards are PENDING. Earlier differing proposals below are historical, not accepted rules.

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](../requirements/urs-addendum-v1.0.md) and [21-decision status register](../requirements/decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


## Architecture and trust boundaries

```mermaid
flowchart LR
  Web["Vue same repository web client"]
  Public["Gallery clients and website visitors"]
  API["Laravel 13 REST api v1"]
  Guard["Authentication authorization and tenant boundary"]
  Modules["Nine owner modules and contracts"]
  DB["PostgreSQL shared database"]
  Queue["Asynchronous workers and scheduler"]
  Store["Private S3 compatible object storage"]
  External["WhatsApp email and neutral face adapters"]
  Monitor["Redacted audit metrics and monitoring"]
  Web --> API
  Public --> API
  API --> Guard
  Guard --> Modules
  Modules --> DB
  Modules --> Queue
  Queue --> Store
  Queue --> External
  Modules --> Monitor
  Queue --> Monitor
```

Trust boundaries are browser/public input → authenticated or constrained public API → authorized owner use case → database/private media → outbound processing. Module separation is not a security control by itself. No database or provider credentials are sent to Vue. Separate native testing PostgreSQL identifiers and safeguards are operationally preserved; this design does not provision or migrate anything.

## Backend, frontend and authentication

Richa selected Sanctum first-party session authentication where appropriate and CUSTOM guest-plus-registered-client support; proposed same-origin Vue SPA with session cookies for the browser; finite, revocable token access is reserved for future approved non-browser clients. This is a Q-05/ADR-003 implementation recommendation, not a new accepted decision. Use CSRF protection for cookie mutations, secure HttpOnly SameSite cookies in production, server-side Policies, validated Form Requests and explicit API Resources.

Vue is not installed/implemented in the present package manifest. Proposed feature pages/components/composables use a shared API client, handle loading/validation/403/404/409/429 states, and render only server-authorized data. Switching agency clears feature caches, cancels in-flight requests and rehydrates permissions; a late response from the previous agency must not populate the new view. Client checks are usability aids, never authoritative business rules.

Messages require English/Gujarati/Hindi under URS-077–081; full UI localization remains Q-15, not an assumed requirement. Responsive desktop/mobile web is current scope; a mobile app remains a future enhancement.

## Persistence, media and asynchronous processing

PostgreSQL is the transactional source of truth. [Database design](database-design.md) proposes tenant-safe keys, history and concurrency rules. Owner Actions coordinate writes; external I/O is not held inside long database transactions.

Private S3-compatible storage holds originals/variants/receipts/selfies according to separate policies. Persist opaque object keys/metadata, not permanent public URLs. Validate authorized upload intents, type/size, completion checksum and parent ownership. Media publication is explicit. Gallery expiry/revocation blocks access without deleting originals.

Queues handle variants, face indexing/search, privacy cleanup and provider delivery; scheduler evaluates reminders and expiry notifications. Carry explicit agency, initiating actor/grant, correlation and idempotency references; reauthorize where lifecycle changes matter and clear worker context afterward. Bound retries/timeouts and retain sanitized failure state. See [integration design](../integrations/README.md). No queue backend or extra package is selected.

Proposed reliability detail: use transactional notification intents/outbox records where a committed booking/payment/gallery event must not lose its notification. Publish after commit, retry at least once, deduplicate locally, and use provider idempotency only where supported. Do not promise exactly-once delivery across external systems (Q-14).

The [proposed async protocol](api-standards.md#proposed-asynchronous-acceptance-and-completion-protocol) makes durable acceptance distinct from completed processing and identifies authorized status reads for existing intake, upload, search/deletion, delivery, registration and association/unlink flows. Status IDs never confer authority. Post-expiry cleanup/status uses a separate purpose-limited privacy-verification proposal that remains Q-12 pending. Business imports/exports are not added to requirements or the API inventory; the shared technical protocol is reusable only if such future scope is separately approved.

Callback workers cannot infer agency from a shared platform account: M08 verifies raw signed bytes against the exact server-configured provider account, resolves one trusted outbound tenant-owned attempt/operation plus authorized binding, rejects unknown/ambiguous mappings and deduplicates provider/account/event before tenant mutation. The [integration protocol](../integrations/README.md#proposed-callback-correlation-protocol--fa-002) defines replay audit and queue rechecks.

Historical event, quotation/payment, gallery, selection and interaction attribution retains stable tenant CRM references independently of global login/linking. Implicit reassignment is denied pending Q-06/Q-07; reporting reads original source facts. G/R selection grants and replacement links share one uniquely scoped allowance owner with atomic first-use creation and a common lock; Q-05/Q-09/Q-21 cardinality, quota and reopening remain pending.

The [API inventory](api-standards.md#endpoint-inventory) has 134 proposed operations, preserving API-001–125 and adding completion/privacy support API-126–134. Each row names one authoritative M01–M09 transport/policy/Action/transaction owner and separate collaborators; the [module accountability map](../modules/README.md#proposed-api-accountability--fa-007) explains cross-owner commands without new modules or forwarding layers. These FA-002/005–008 corrections are doc-only proposals, not approved schema/routes or Phase 1 authorization.

## Security, privacy and operations

[Multi-tenancy](multi-tenancy.md), [security/NFR targets](security.md) and [face architecture](face-recognition-architecture.md) define boundaries. Separate platform operations, agency memberships and client resource permissions; public intake and guests receive constrained contexts. Registered-client resource access is conditional on ADR-004 clarification, never an implemented membership bypass.

Proposed monitoring: request latency/errors/denials, queue lag/retry/dead-letter counts, notification duplicates, storage growth, face-processing costs/version drift and projection freshness. Log request/job correlation and non-sensitive entity references; never raw credentials, signed URLs, photos, selfies or biometric vectors. Security audit changes and provider decisions must remain attributable.

Start with one deployment and independently sized workers. Scale stateless API replicas behind correctly configured sessions/cache, batch queries/eager loads, bounded pagination, tenant-leading indexes, async media/AI and reporting projections. Capacity/availability numbers are proposed targets in Q-19, not verified guarantees. Backup/restore, data-retention and deletion evidence remain Q-12/Q-20.

## Documentation map and approval boundary

- [Module catalogue](../modules/README.md): logical owners and public interfaces.
- [Workflows](../requirements/business-workflows.md): actors, proposed transitions, failure paths.
- [Database](database-design.md) and [API](api-standards.md): concrete provisional contracts.
- [Traceability](../requirements/requirement-traceability.md): all 112 original requirements.
- [Roadmap](../development/implementation-roadmap.md): proposed milestones and task allocation.
- [Decision register and approval checklist](../requirements/decision-register.md): open choices, risks and blockers.

Current code remains the Laravel skeleton; local security-foundation completion does not implement these business features. No PostgreSQL live isolation, migration, hosted CI or production behavior is verified by this design.

## Reconciled owner directions and global client access

Richa conditionally retains the nine modules, invite/approval-led agency onboarding and atomic first eligible Admin, explicit capability/support controls, full 112-requirement acceptance, privacy categories and explicit integration/backup/audit ownership. Only directions are selected; Brijesh/joint approval, detailed role/linking/privacy decisions and numerical NFR values remain pending.

M01 provides one global login for staff/registered clients. M02 keeps agency-owned CRM profiles and audited verified identity associations. M06 owns stable gallery recipients and distinct guest/account resource grants. A registered account can return to explicitly authorized resources across agencies without being a staff member; registration and contact matches never grant access. Persistent authentication never overrides gallery expiry/revocation or transfers selections/consent. Shared owner Actions serve both G and R access contexts with separate CSRF/session semantics and explicit authorization selection.

Literal ADR-004 membership wording requires controlled joint-owner/Development Lead clarification before this registered-client resource design is finalized. Provider-neutral face ports remain unchanged under ADR-005: Richa's Python candidate/optional-boundary interpretation is in the pending-joint addendum, not a selected production provider. Both platform-owned and agency-owned integration accounts require authorized tenant bindings and secret access.

The roadmap's foundation candidates are not implementation authorization. Live PostgreSQL verification, privacy/provider evaluation, hosted CI, numerical acceptance and backup/restore evidence remain separate gates.
