# Pixera proposed security and measurable NFR design

> Latest owner reconciliation — 2026-11-28: Q-04 now records Richa's full audited SaaS Super Admin agency management and fully customizable agency roles, not a mandatory temporary/read-only support grant. Explicit platform operation/target scope, protected audit, delegation limits, sensitive-data restrictions and last-active-Admin continuity are proposed safeguards pending joint approval; no global tenant-filter disabling or secret/biometric/impersonation access is implied. See the [current approval proposal](../development/foundation-approval.md). Richa's business direction is selected; Brijesh/joint approval and new safeguards are PENDING. Earlier differing proposals below are historical, not accepted rules.

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](../requirements/urs-addendum-v1.0.md) and [21-decision status register](../requirements/decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


## Security boundaries and controls

Member requests authenticate through the approved Sanctum direction, resolve membership-verified agency context and authorize each owner resource/action. Proposed same-origin cookie flow requires CSRF protection, session rotation/logout invalidation, production Secure/HttpOnly/SameSite cookies and explicit origins. Account/token policies, idle timeout, client-grant identity and Super Admin scope need Q-04/Q-05 approval. See [official Sanctum guidance](https://laravel.com/framework/docs/13.x/sanctum); no framework configuration is edited here.

Public intake grants only scoped enquiry creation. Gallery grants permit only configured gallery operations and never imply an agency membership. Treat uploaded filenames, templates, branding inputs, filters, sort fields, nested IDs and provider callbacks as untrusted. Deny cross-tenant references before persistence. Use explicit resource fields; hide credentials, token hashes, signed URLs and biometric internals.

Store private media in nonpublic object storage; authenticate/authorize upload completion and delivery. Validate bytes/type/size/checksum, reject unsafe paths and do not treat MIME/extension alone as safe content. Malware scanning/content processing approach is a Q-13 implementation choice, not a new dependency selection. Prefer proxy-mediated downloads where immediate revocation is required; a presigned object URL remains usable until its own expiry and must not be described as instantly revoked.

Actor/agency/correlation/outcome audit facts are append-only through controlled writes, with redacted changes and no raw secrets/selfies/vectors. Separate migration, application and audit permissions in future deployment; never run a production app as a database superuser. Backups, logs, provider payloads and derived indexes remain subject to data-access/retention policies, not just primary tables.

Use environment-provided secrets, no credentials in Git/exports/frontend, protected keys and production debug off. Rate-limit login, public forms, uploads, face processing and heavy reports by the correct account/agency/grant plus IP dimensions. Return non-enumerating errors; do not leak another agency's existence through validation/counts/timing detail.

## Candidate measurable NFR targets

Every row is **Proposed / Pending**. The stated test matrix and reference environment must be fixed and approved before a target is binding. These values are not already achieved. Workload-sensitive media/AI operations have separate approved budgets; metrics cannot be generalized from the local skeleton.

| Original ID | Category | Proposed measurable acceptance target | Decisions | Required owner approval |
| --- | --- | --- | --- | --- |
| NFR-001 | Security | Zero unauthorized cross-agency reads/writes/downloads/searches in the defined API, repository, worker, cache and storage negative test matrix; direct tenant FK violations rejected. Any future separately approved import/export must meet the same isolation boundary; none is added to current business scope. | Q-04/Q-05 | Security owner + Development Lead |
| NFR-002 | Authentication | Proposed browser idle session 30 minutes; rotate session on login, invalidate on logout, reject invalid CSRF on every cookie mutation; all login/logout success/failure/replay tests pass. | Q-05/Q-19 | Product Owner + security owner |
| NFR-003 | Authorization | Every inventoried protected endpoint/owner command/job has allowed/denied role and cross-tenant tests; no permission granted merely by frontend visibility or platform role name. | Q-04 | Product Owner + Development Lead |
| NFR-004 | Performance | Candidate reference load: 50 concurrent users across 10 agencies and 100,000 asset metadata rows; p95 API reads ≤500 ms and synchronous writes ≤1 s, excluding object transfer/AI/provider wait. Hardware/dataset/mix must be fixed before acceptance. | Q-19 | Product Owner + operations/Development Lead |
| NFR-005 | Scalability | Provision 100 isolated agency fixtures without one deployment per agency; scale API/worker replicas under documented resource/cost budget and repeat isolation tests. This is a benchmark point, not a capacity ceiling. | Q-19/Q-21 | Product Owner + operations owner |
| NFR-006 | Availability | Candidate 99.5% monthly service availability measured at the API edge; owners define maintenance exclusions and dependencies before this becomes an SLO/SLA. | Q-19 | Product Owner + operations owner |
| NFR-007 | Data Backup | Candidate database/media backup at least daily, RPO ≤24 h, RTO ≤8 h, 30-day retention and quarterly isolated restore drill. Owners must review media volume, cost, privacy/deletion and exact definitions. | Q-12/Q-20 | Product Owner + operations/privacy owners |
| NFR-008 | Data Privacy | All defined private-media/biometric access and deletion negative tests pass; no raw secrets, selfies, signed grants or vectors in logs/resources; active consent and grant checked for every face-processing stage. | Q-05/Q-12 | Privacy/security owners |
| NFR-009 | Usability | Candidate ≥90% completion across a documented set of core booking/gallery tasks by at least 5 representative users; record failures and accessibility/usability criteria rather than claiming simple UI by inspection. | Q-19 | Product Owner + client representatives |
| NFR-010 | Compatibility | Candidate latest two stable major versions of Chrome/Firefox/Edge/Safari desktop plus iOS Safari and Android Chrome, with versions/devices pinned per release; run agreed core journeys. No mobile app or UI-language scope inferred. | Q-15/Q-19 | Product Owner + frontend/Development Lead |
| NFR-011 | Audit Trail | 100% of the approved sensitive-operation catalogue emits agency/actor/resource/time/correlation/outcome audit facts; application role cannot update/delete accepted audit facts. Candidate 365-day metadata retention pending privacy review. | Q-12/Q-20 | Product Owner + privacy/operations owners |
| NFR-012 | File Management | Every upload/download has owner validation and content checks. Candidate image limit 25 MiB (JPEG/PNG/WebP) and video 2 GiB (MP4), pending agency-format/quality approval; reject unexpected type/oversize/checksum and prove private delivery/revocation. | Q-05/Q-13 | Product Owner + security/Development Lead |

Original source constraints still apply if an owner rejects these candidate values. “Proposed” is not a waiver of agency isolation, secure login/logout, consent or authorized file access.

## Planned evidence and tests

- Unit tests: exact monetary arithmetic, status/permission decisions, language fallback and idempotency-key derivation using synthetic data.
- Feature/API tests: successful and denied auth/session/CSRF, route/resource scoping, validation, pagination bounds, rate limits, safe error/resources, replay/conflict handling.
- PostgreSQL integration/repository tests: composite tenant/parent keys, unique schedule/payment keys, transaction rollback, row/version locks, selection-limit races and financial history consistency.
- Queue/provider/storage tests: stale/revoked membership/grant/consent, worker context reset, retry ambiguity, duplicate callbacks, private object ownership and provider deletion.
- Load/restore/browser acceptance: approved workload metrics, projection freshness, disaster recovery and supported browser journeys; accessibility/usability criteria approved under Q-19.
- Use Pest and installed tooling; no additional package is installed/approved by these plans. PostgreSQL tests need independently verified isolated infrastructure. No global RefreshDatabase or new migration is authorized.

NFR tests are cross-cutting; the [matrix](../requirements/requirement-traceability.md) gives primary owners and planned evidence labels without certifying a pass. Live PostgreSQL remains deferred and APPROVED=no; hosted CI/business acceptance and the face benchmark remain unexecuted.

## Additional proposed security acceptance cases

- A gallery grant is not authority over every recipient's private state. Deny another subject/grant's consent, selfie, search/results and selections even within the same agency/gallery; replacement links preserve approved selection limits.
- A separate guest CSRF bootstrap/session supports unauthenticated link exchange without replacing the member session. Validate CSRF for cookie mutations; no blanket exemption.
- Personalized mode constrains listing, bytes/variants and selection writes. Full Gallery is independently authorized; no-match/provider failure never broadens access.
- Validate immutable final object keys or exact versions/checksums; outstanding staging uploads cannot overwrite accepted assets. Fence deletion with generations, track late provider/upload artifacts and do not report completion prematurely.
- Preserve the last eligible active Agency Admin under concurrent changes; verify assignment-level field/transition permissions and same-business-parent constraints.
- Revocation denies future authorized delivery; it cannot erase previously downloaded bytes. Post-expiry privacy request verification and selection visibility after biometric deletion remain owner decisions.

## Proposed audit-correction security cases — FA-002/005–008

- Shared provider-account authenticity alone cannot select a tenant. Verify raw signed bytes under the exact server account, resolve one persisted outbound attempt/operation with matching authorized binding, then mutate tenant state. Test shared-account ambiguity, forged tenant/account, unknown/mismatched correlation, duplicate/conflicting replay, callback-before-response and stale queued work. Deduplicate by provider/account/event and retain redacted rejection/replay audit; see the [callback protocol](../integrations/README.md#proposed-callback-correlation-protocol--fa-002).
- Preserve original tenant CRM attribution across event, quote/payment, gallery/subject, selection and interaction histories. Contact changes and linking/unlinking cannot merge ownership. Deny implicit same-agency event-client reassignment until Q-06/Q-07 approve freezing or an audited-transfer design; verify reports do not reattribute old facts via current event/client/user joins (Q-08).
- Race simultaneous G/R first use, replacement links and independent sets against one unique (agency,gallery,stable subject) allowance owner. Atomically create/resolve and lock that common owner before set creation/count/write; scoped set-owner FKs reject another subject. Exact counting, quotas/cardinality and reopening remain pending Q-05/Q-09/Q-21.
- Each API operation has one endpoint policy/Action/transaction owner; collaborators check their own public contracts and cannot bypass source-parent permissions. Planned contract tests follow the [owner mapping](../modules/README.md#proposed-api-accountability--fa-007), including conversion rollback and task ownership.
- Durable async acceptance exposes only an authorized status Location, never queue IDs or processing secrets. Test failure/retry/changed-payload replay, revoked or foreign polling proof, expired receipts, terminal-state races and no premature delivery/erasure completion. API-126–134 are proposed completion/privacy support, not business capability evidence.
- Post-expiry privacy requests use separately verified request/subject-bound D authority for cleanup/status only; possession of an expired grant, email match or consent ID is insufficient. Q-12 verification, proof issuance/recovery and retention remain pending; API-133/134 and D use on API-127 stay disabled until approved. No gallery/search access exception follows. Required system cleanup proceeds after user authority ends.

These are planned acceptance cases, not executed application, PostgreSQL or provider tests. The [async protocol](api-standards.md#proposed-asynchronous-acceptance-and-completion-protocol) may support future separately approved imports/exports; this correction adds no such business requirement or endpoint. Q-05 still requires both controlled ADR-004 reconciliation and original source §7 authorized-link clarification before registered-resource implementation.

## Reconciled identity and approval boundaries

Richa selected explicit capabilities/audited support and separate privacy categories; exact matrix, proof, linking, consent wording, retention/legal requirements and deletion deadlines remain pending. Agency membership, registered R resource entitlements and guest G grants are distinct. A global principal across agencies gets no global CRM/media rights. Registration, matched contacts or a client_identity_link alone never authorize; linking proof and explicit grants need approved controls. Coexisting cookies never union privileges. Guest/member CSRF/session isolation, replay checks, expiry/revocation, stable subjects and denial of automatic biometric-history transfer apply to both access paths.

Registered-client tenant authorization without membership remains conditional on controlled joint-owner/Development Lead reconciliation of unchanged ADR-004. Audit identity association and grant create/confirm/revoke/expire/unlink, denied attempts and account suspension without raw proof/token values. Confirm the event catalogue and retention before persistence. No biometric processing is enabled before applicable privacy approval.

## NFR target approval register

This is the separate **target approval table** requested under Q-19. Candidate values remain in the [candidate measurable NFR targets](#candidate-measurable-nfr-targets) table above; refer to that row as the proposed value, not a selected number. Richa selected only retaining them for discussion. Every target row is **PENDING JOINT APPROVAL / NOT VERIFIED**. Accepted security/tenant-isolation obligations remain mandatory even while measurements are unapproved.

| Original ID | Candidate target reference / unresolved parameters | Required target reviewers | Numerical/measurement approval | Achieved evidence |
| --- | --- | --- | --- | --- |
| NFR-001 | Above NFR-001 negative-access/constraint matrix; approve path/test inventory | Security owner + Development Lead + joint owners | PENDING; no target signoff/date | NOT VERIFIED for business implementation |
| NFR-002 | Above NFR-002 idle timeout/session/CSRF measurement; timeout not selected | Product Owner + security owner + joint owners | PENDING | NOT VERIFIED |
| NFR-003 | Above NFR-003 capability/path coverage matrix; detailed permissions pending Q-04 | Product Owner + Development Lead + joint owners | PENDING | NOT VERIFIED |
| NFR-004 | Above NFR-004 candidate concurrency/dataset/latency; workload/hardware/cost need approval | Product Owner + operations/Development Lead + joint owners | PENDING | NOT VERIFIED |
| NFR-005 | Above NFR-005 candidate agency fixtures/scaling/resource budget | Product Owner + operations + joint owners | PENDING | NOT VERIFIED |
| NFR-006 | Above NFR-006 candidate availability percentage and maintenance exclusions | Product Owner + operations + joint owners | PENDING | NOT VERIFIED |
| NFR-007 | Above NFR-007 candidate frequency/RPO/RTO/retention/restore cadence; all Q-20 values pending | Product Owner + operations/privacy + joint owners | PENDING | No backup/restore capability implemented or verified here |
| NFR-008 | Above NFR-008 privacy/deletion/redaction matrix; Q-12 policies/consent/legal deadlines pending | Privacy/security + joint owners | PENDING | NOT VERIFIED |
| NFR-009 | Above NFR-009 usability completion/sample/task/accessibility proposal | Product Owner + client representatives + joint owners | PENDING | NOT VERIFIED |
| NFR-010 | Above NFR-010 candidate browser/version/device matrix; pin per release | Product Owner + frontend/Development Lead + joint owners | PENDING | NOT VERIFIED |
| NFR-011 | Above NFR-011 candidate coverage/audit-retention; Q-20 event catalogue/access/integrity pending | Product Owner + privacy/operations + joint owners | PENDING | NOT VERIFIED |
| NFR-012 | Above NFR-012 candidate file formats/sizes/private delivery; Q-13 deferred | Product Owner + security/Development Lead + joint owners | PENDING | NOT VERIFIED |

Approval records must supply actual selected values/definitions, named approvers, date, reference environment and evidence plan; no placeholders are signatures. Privacy/financial/media/audit/backups have separate policies under Q-12. Q-20 selects explicit coverage, operational responsibilities and restore verification only: exact RPO/RTO, backup frequency, all retention values and audit retention remain pending. Documentation does not implement or verify backup/recovery. Source/provider retention and deletion rules must be reviewed before any data is stored under them.
