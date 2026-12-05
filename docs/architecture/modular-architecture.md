# Pixera modular monolith proposal

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](../requirements/urs-addendum-v1.0.md) and [21-decision status register](../requirements/decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


## Runtime and boundaries

One Laravel 13 deployment hosts versioned REST use cases and module contracts. Workers may scale separately without becoming independently owned business microservices. Vue remains in the same repository, consuming APIs. No business module exists merely because this proposal names it.

```mermaid
flowchart LR
  API["Versioned REST boundary"]
  IAM["M01 verified identity and agency"]
  Owner["Owning module Action"]
  Repo["Domain repository contract"]
  Eloquent["Tenant scoped Eloquent implementation"]
  Other["Other module public contract"]
  Events["Committed events and jobs"]
  API --> IAM
  IAM --> Owner
  Owner --> Repo
  Repo --> Eloquent
  Owner --> Other
  Owner --> Events
```

Cross-module calls can be bidirectional at the business level (Bookings asks Finance for a quotation snapshot; Finance checks BookingContext). Avoid cyclic PHP construction dependencies by keeping narrow read contracts and orchestration interfaces; never exchange internal model instances. Do not create a dependency-injection graph where each service constructor eagerly requires its caller. Commands needing multiple owners use explicit orchestration/committed events, not distributed transactions or remote HTTP calls within this monolith.

## Proposed placement and registration

Candidate root: `app/Modules/<Module>/`; create only layers a real use case needs. Controllers/Form Requests/Resources form transport boundaries; Actions own workflows/transactions; cohesive Services own reusable capabilities; DTOs express validated contracts; Policies authorize; repository contracts express domain persistence intent and Eloquent implementations hide scoped queries. Models own relationships/casts, not global workflow coordination. Events/jobs/listeners preserve actor/agency context.

Future implementation would explicitly register owner providers/bindings and policies through Laravel's existing bootstrap conventions; register module route files once under the shared `/api/v1` middleware/version boundary. Keep discoverability explicit and dependency order documented; do not introduce a third-party module loader. Existing global User and skeleton migrations need a reviewed compatibility plan, not an automatic move.

Migrations can remain centrally discoverable in `database/migrations` with logical owner recorded; module-specific migration directories are not selected here. Test discovery can use existing Pest Unit/Feature suites with module subdirectories. PostgreSQL-specific repository/constraint/concurrency tests require the unchanged isolated profile after live verification. No global RefreshDatabase is authorized.

## Repository and transaction design

- Use meaningful contracts such as `FindAccessibleGallery`, `PaymentHistory`, or `AssignedEventCalendar`; do not require a universal BaseRepository or CRUD wrapper for every model.
- Inputs contain verified agency context and bounded typed filters/sorts/page size. Implementations start tenant-scoped and constrain nested relations, eager loading, joins and aggregates. No controller database queries.
- Actions own an atomic business transaction, unique/idempotency constraints and row/version locks. Repository methods do not secretly commit independent transactions. External storage/providers/notifications run after commit through retryable jobs.
- Read-only reporting uses owner-published facts or approved read contracts; a projection is rebuildable and not a second financial ledger. Cross-owner joins must be explicitly reviewed, agency-scoped and exposed through a documented reporting interface.
- Contract tests prove actor/tenant propagation and compatibility; repository tests exercise real PostgreSQL queries/constraints once infrastructure is approved. Existing SQLite tests do not establish this behavior.

The [roadmap](../development/implementation-roadmap.md) proposes ownership between richa/brijesh; these are task-allocation recommendations, not architectural ownership approvals.

## Phase 0.4.11 boundary reconciliation

The nine modules are retained by Richa under CONDITIONAL Q-21, pending joint owner review; their contracts and developer allocations are not accepted implementation commitments. M01 owns the single global login, agency membership and session identity; M02 owns tenant CRM clients and audited client_identity_links; M06 owns stable recipient subjects plus guest/account resource grants. M07 consumes a verified GalleryAccessContext (G/R authorization kind+ID, principal where present, agency/gallery/subject/lifecycle) and never decides gallery authority from a face match.

Member administration and client-resource contracts remain distinct. A repository cannot turn a global user, matched contact or CRM identity link into access; require verified owner-issued resource scope. Cross-module calls carry exactly one active authorization context and may not union guest/member/client permissions. Account linking and revocation need public owner contracts and atomic local evidence, not another module's internal ORM imports.

Controlled Q-05/Q-21 clarification of unchanged ADR-004 is required before implementing nonmember registered-client tenant access. This protects ADR authority while retaining the conditional direction. Q-06/Q-07/Q-09/Q-13/Q-14 and other early-dependent deferrals must be resolved or explicitly fenced before foundation DTOs/schema bake in their values.
