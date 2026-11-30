# Pixera proposed tenant isolation design

> Latest owner reconciliation — 2026-11-28: Initial implementation is ordinary agency-member authentication only. That bounded member context is compatible with existing ADR-004. Nonmember full platform agency management requires the proposed controlled ADR-004 amendment before execution; future client/guest entitlements and authorized-link interpretation remain deferred. No accepted ADR is changed or tenant guard bypass enabled. See the [current approval proposal](../development/foundation-approval.md). Richa's business direction is selected; Brijesh/joint approval and new safeguards are PENDING. Earlier differing proposals below are historical, not accepted rules.

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](../requirements/urs-addendum-v1.0.md) and [21-decision status register](../requirements/decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


## Context resolution and data ownership

One global Pixera identity serves staff and registered clients across agencies; agency memberships/roles authorize agency administration only. Registered resource access is separate and still provisional. Agency clients, events, financial data, staff, tasks, media, face processing, referrals and communication records are tenant-owned. Reporting projections and audit facts retain agency context. Richa selects full audited SaaS Super Admin agency management through explicit protected platform authority and deliberate target-agency selection, separate from ordinary membership. Proposed nonmember platform execution is gated on ADR-004 amendment and safeguard approval; it does not use a mandatory temporary tenant-support grant or disable tenant constraints.

Proposed agency-member API paths contain `/agencies/{agency}/...`. Middleware authenticates, checks active membership/capability, resolves a request-scoped immutable context and scopes route binding. A supplied agency ID/header is a selection request only. Missing/ambiguous/unauthorized context fails closed before queries/side effects. Owner Actions and repositories also verify context/resource ownership rather than relying exclusively on middleware or global scopes.

Public website intake resolves an active agency from a configured public form key and grants only bounded enquiry creation. Gallery clients exchange a valid, nonrevoked, unexpired link for a constrained grant tied to agency, gallery and permissions; no list/search endpoint for arbitrary agencies becomes available. These are separate constrained contexts, not a shortcut into member APIs.

## Defense across boundaries

| Boundary | Proposed invariant / negative test |
| --- | --- |
| Queries and route binding | Every parent/child lookup, filter, aggregate and eager-loaded relationship is constrained to the resolved agency. Unknown/cross-tenant resource references return non-enumerating 404 or the documented authorization response. |
| Validation | exists/unique/reference checks include agency and, where needed, event/gallery parent. A known ID from another agency never validates. |
| Database | Non-null agency key, referenced composite unique keys and matching foreign keys prevent cross-tenant relationships even outside Eloquent. Global identity references are deliberate exceptions. |
| Policies | Check membership activity, capability, assignment/grant and resource ownership for each read/write/download/export. Frontend role values never authorize. |
| Cache and projections | Key contains agency plus resource/context/version; grant-sensitive responses are not shared publicly. Reports/projections never aggregate another agency implicitly. |
| Jobs and scheduler | Carry agency and source actor/grant; recreate isolated context, recheck relevant access/consent, and clear context in finally. Scheduler iterates explicit eligible agency records. |
| Storage and gallery | Key namespace includes agency/gallery; owner metadata is checked before upload, publication, signed delivery or selection. Revoked/expired grants deny new access. |
| AI/provider | Collection/index keys include agency and gallery plus generation/version; input/output IDs are mapped and checked by the owner. Unknown or stale results fail closed. |
| Integrations | Bind credentials/provider events to a configured agency account, verify callbacks and idempotency, and reject foreign recipient/resource references. |
| Platform administration | Proposed explicit protected platform permission, target-agency selection and audited reads/writes; no membership or temporary-support default, no unscoped repository escape. ADR-004 amendment and sensitive-data safeguards must be approved before execution. |

A database FK is not an authorization check, and a tenant global scope is not the only isolation mechanism. [PostgreSQL row-level security](https://www.postgresql.org/docs/17/ddl-rowsecurity.html) is an optional later defense, not assumed by ADR-004 or this implementation plan.

## Required planned tests and operational limits

Each affected path needs permitted-member, inactive/nonmember, different-agency, missing-context and nested-parent mismatch tests. Reuse a user with two memberships to prove correct agency switching; prove a worker processing agency B after A has no A context. Test report/cache/storage/face outputs, not just controller status codes. Test concurrent/idempotent mutations and direct constraint rejection on PostgreSQL.

The existing private PostgreSQL profile/roles/services and `STORIX_PGSQL_TESTING` are unchanged. `PGSQL_TEST_APPROVED=no` remains intact; live verification is deferred. Future database tests must pass the existing guard and approved infrastructure checks before any refresh/migration. SQLite-only success is not tenant-security evidence.

## Proposed intra-gallery and lifecycle boundaries

Tenant isolation also requires same-agency nested-parent and same-gallery different-subject denial. Stable recipient/subject ownership applies to grants, consent, selfies, searches and selection allowance; link replacement does not reset limits. Personalized reads, variants, downloads and selection writes revalidate subject-owned match eligibility. Default deny unresolved cross-grant state sharing (Q-05/Q-09/Q-12).

Test two subjects/grants in one gallery, revoked/replaced grants, late upload/provider completion after deletion, immutable accepted object versions and missing lifecycle context. Last-admin changes require serialized agency checks, including global user deactivation across memberships. These complement, rather than replace, negative cross-agency tests.

## Member, registered-client and guest scope reconciliation

For staff administration, active agency resolution still requires the authenticated user's valid membership/capability. For registered clients, the Proposed resource context instead derives from an explicit valid client_resource_grant for the principal/agency/gallery/stable subject; no membership is implied or required by the selected direction. Guest contexts derive from limited expiring revocable grants. These contexts are selected explicitly; never infer tenant from caller input or union permissions when guest and user cookies coexist.

CRM clients remain agency-owned. A global identity may be explicitly associated with records in multiple agencies, but links and email/phone equality authorize nothing by themselves. Each resource grant, query, cache key, job, object delivery, selection and face request rechecks tenant/subject/authorization kind+ID and current lifecycle. Own-grant discovery cannot enumerate unrelated agencies/CRM clients. Agency A may neither inspect nor modify the identity's agency B records. Revocation and account suspension invalidate dependent access; linking does not transfer private biometric history.

**Unchanged ADR-004 has a literal compatibility gap:** its membership requirement covers every authenticated tenant-scoped request. Q-05/Q-21 must obtain joint-owner/Development Lead clarification via a separately authorized controlled ADR clarification/revision before the registered-client exception is finalized or implemented. This document records the conditional design, not a silent ADR override. Shared database, explicit tenant keys and fail-closed isolation remain intact.

Additional planned negatives: same login with one permitted agency/gallery and no entitlement in another; valid login but no grant; contact match without linking proof; linked CRM record without grant; expired/revoked account grant; session/guest-cookie confusion; different subject in same gallery; proof replay; unlink/deactivation during queued work and idempotent replay. PostgreSQL tests require existing guard approval; no test/migration is executed here.
