# Pixera final member-first implementation plan

## Current owner amendment — 2026-12-03

The [consolidated milestone approval](foundation-approval.md#consolidated-registrationlogin-milestone--owner-amendment-2026-12-03) supersedes the previous six/eight allocation for current work. **Richa implements every P1 task; Antigravity performs subsequent independent review.** No Brijesh handoff is required. Public agency self-registration is now authorized, with atomic first-Admin provisioning and no automatic login or agency selection. The earlier plan and allocations below are retained as historical evidence, not current assignment authority.

| Task | Current responsibility | Implementer | Independent reviewer |
| --- | --- | --- | --- |
| P1-01 | Member context | Richa | Antigravity, pending |
| P1-02 | Global identity | Richa | Antigravity, pending |
| P1-03 | Agency/membership persistence | Richa | Antigravity, pending |
| P1-04 | Tenant-aware repositories | Richa | Antigravity, pending |
| P1-05 | Agency registration/onboarding | Richa | Antigravity, pending |
| P1-06 | Employee invitations/lifecycle | Richa | Antigravity, pending |
| P1-07 | Authentication/session security | Richa | Antigravity, pending |
| P1-08 | Custom roles/permission checks | Richa | Antigravity, pending |
| P1-09 | Versioned APIs | Richa | Antigravity, pending |
| P1-10 | Audit/historical attribution | Richa | Antigravity, pending |
| P1-11 | Platform agency management | Richa | Antigravity, pending |
| P1-12 | Simulated identity delivery | Richa | Antigravity, pending |
| P1-13 | Integrated security tests | Richa | Antigravity, pending |
| P1-14 | Integration/quality verification | Richa | Antigravity, pending |

The current bounded milestone implements registration → native sign-in → identity-only session → explicit studio selection → current-membership/permission-checked dashboard → logout. It does not complete every task above or authorize future module features. See [activation and acceptance](identity-runtime-activation.md) for the exact operational gate, API surface and owner actions. Seven new proposed migration tables use UUID agency/member/role keys and global existing integer user keys; composite constraints reject foreign tenant role links. The initial customizable role receives only the catalog's implemented dashboard.view capability. No role/member mutation API is exposed.

Independent source verification is not business/runtime acceptance. The original local URS checksum matches; applicable PostgreSQL target/migration approval, testing service/private credential/TLS checks and Antigravity review remain required. SQLite never becomes the running application's fallback. Prior unrelated deferred requirements retain their gates. Ownership reassignment grants no Git-history operations or automatic database writes.

Recorded 2026-11-28. [Joint approval evidence](foundation-approval.md#final-joint-approval-evidence) is owner-reported, including the existing allocation and bounded P1-01/pure P1-12 scope. **No coding authorization has been received; no code is created here.** Earlier pending-only records below are preserved history. All original 14 IDs, full-product scope and affected-work gates remain.

## Confirmed allocation and dependency sequence

Brijesh approval is reported by Richa; both-owner approval is reported in the additional confirmation. No direct Brijesh signature or individual timestamp is invented. No further Richa assignment confirmation is needed for the unchanged listed allocation. Six versus eight tasks does not measure effort.

| Work | Owning component / scope | Implementer | Reviewer | Required dependencies / first gate |
| --- | --- | --- | --- | --- |
| P1-01 | M01 pure member context/selection | Richa | Brijesh | Source evidence, contract handoff, actual agent instructions, coding authorization |
| P1-02 | M01 global identity compatibility | Richa | Brijesh | P1-01/identity/privacy contracts; PG before persistence |
| P1-03 | M01 agencies/memberships/constraints | Brijesh | Richa | Identity/schema/protected-Admin decisions, verified PG and migration authorization |
| P1-04 | M01 meaningful tenant-aware repositories | Brijesh | Richa | P1-03 approved use cases; no universal CRUD |
| P1-05 | M01 agency creation/approval/first Admin | Brijesh | Richa | P1-02–04, real onboarding/proof rules and applicable platform ADR gate |
| P1-06 | M01 employee invitation/member lifecycle | Brijesh | Richa | Persistence/role contracts, acceptance/delegation/continuity proof rules |
| P1-07 | M01 member authentication/session | Richa | Brijesh | Identity/membership/session/CSRF/recovery policy; no client flow |
| P1-08 | M01 custom roles/permission/resource policy | Richa | Brijesh | Membership facts contract and exact role-combination/delegation/schema/continuity approval |
| P1-09 | M01 versioned transport | Richa | Brijesh | Approved implemented subset; role/recovery/platform API gaps reviewed first |
| P1-10 | M01 audit/closure/historical attribution | Brijesh | Richa | Membership/role/audit/privacy/closure contracts, PG where used |
| P1-11 | M01 full audited platform management | Brijesh | Richa | P1-08/10, exact controlled ADR-004 amendment and sensitive-data safeguards |
| P1-12 | M01 pure simulated delivery contract/fake | Brijesh | Richa | Own actual agent verification, contract handoff, source evidence, coding authorization; no P1-01 implementation dependency |
| P1-13 | M01 integrated security/isolation tests | Richa | Brijesh | Approved implemented slices; verified PG for constraints/races |
| P1-14 | Integration / hosted CI evidence | Brijesh | Richa | Reviewed packages; separately authorized publication/integration |

P1-06/P1-08 share reviewed interfaces, not circular runtime calls. Agree member-facts and capability boundaries before their consumers. One author owns each provider/route/bootstrap/test configuration or migration-ledger change per integration slice. richa/brijesh remain personal branches, development integration, main stable; master/feature responsibilities remain unspecified.

## Exact P1-01 task specification

**Non-authorizing member-context contract and fail-closed selection rules.** M01 Identity and Organizations; requirement sources NFR-001/003/008, URS §3/§7 rules 1–2 and ADR-004. These are derived acceptance rules, not new original requirement text.

Implementation/review: Richa → Brijesh, owner-reported accepted. The exact low-level shape below is a proposed developer handoff for the next authorization, not a new approved schema/security policy.

Allowed candidate files only:

- app/Modules/IdentityAndOrganizations/DTOs/MemberContext.php
- app/Modules/IdentityAndOrganizations/DTOs/MemberCandidate.php
- app/Modules/IdentityAndOrganizations/Actions/SelectMemberContext.php
- tests/Unit/Modules/IdentityAndOrganizations/SelectMemberContextTest.php

App namespace follows those paths. Create only justified files when coding is authorized, using applicable generators; do not scaffold the whole module. A separate exception/result type is unnecessary unless the contract review establishes its value. No providers, routes, shared configuration, models, repositories or generic services.

**Contract handoff proposal:** a deterministic selector receives a positive integer principal reference, one explicitly selected nonempty agency reference and a finite list of typed candidate membership snapshots. Each snapshot contains principal reference, agency reference, membership reference and active boolean. Membership/agency references are opaque nonempty strings for this pure slice, not a settled database UUID/key policy; do not cast/trim/case-normalize caller identifiers into a match. Reject malformed identifiers (including blank/whitespace-only or control-character strings), wrong field types and incomplete inputs. Future integration must provide independently checked current membership facts; the snapshot and output never certify that proof.

Reject missing selection even with a single candidate. Reject no exact selected-agency match, wrong-principal candidates, inactive selected membership, duplicate/ambiguous selected memberships and malformed candidates rather than silently discarding invalid evidence or falling back to the first agency. A multi-agency list can yield one explicitly selected matching active candidate; it must never union rights. Define consistent invalid/ambiguous rejection outcomes in the handoff, without transport statuses or sensitive input in exceptions.

A successful immutable MemberContext carries only the exact principal/agency/membership references. No role list, permission grant, admin bypass, bearer token, authenticated flag, database lookup or “verified authorization” assertion. Constructing/possessing it must not authorize anything. Actual membership/auth/policy rechecks belong to later separately authorized integration.

**Synthetic unit coverage:** valid explicit A selection; explicit B selection from two agency candidates; missing/empty selection; no match; principal mismatch; inactive selected candidate; duplicate/ambiguous selected membership; malformed/empty/control-character references and wrong types; no fallback to another valid agency when selected input fails; exact case-sensitive matching; stable deterministic output; immutable input/output behavior. Use no real names/contact data and no Laravel application/DB boot. Test behavior, not method forwarding or framework internals.

**Acceptance:** every success returns exactly the selected references; every invalid/ambiguous case fails closed without side effects; no implicit agency choice or authority assertion; no dependencies on delivery/platform/client implementations. No DB/network/auth/grants/frontend/migrations/real identity data. No invented booking/finance/role inheritance rules.

**Required gates / Done:** run the focused unit file under explicit phpunit.xml, then the existing isolated SQLite suite; configured PHPStan level 5, Pint check-only, Composer validation/platform/advisory, and diff/whitespace checks. Existing PHPStan scope includes new app code but not tests; successful focused unit execution remains essential. Follow authorized future PHP-format rules while preserving other edits; this closure execution uses check-only. Review all new files and exclusions, record requirements/tests, get Brijesh cross-review, retain all unresolved runtime gates. No commit/push/merge without separate authority. Done for this pure task is not runtime tenant-security verification.

## Exact pure P1-12 task specification

**Simulated invitation/recovery delivery contract and recording fake.** M01 identity-delivery component, not implementation of M08 live messaging. Sources NFR-002/008/011, Q-18 and the member onboarding direction. No numbered live-messaging requirement is claimed implemented.

Implementation/review: Brijesh → Richa, owner-reported accepted. Allowed candidate files only:

- app/Modules/IdentityAndOrganizations/Contracts/SimulatedIdentityDelivery.php
- app/Modules/IdentityAndOrganizations/DTOs/SimulatedDeliveryRequest.php
- app/Modules/IdentityAndOrganizations/DTOs/SimulatedDeliveryReceipt.php
- tests/Fakes/IdentityAndOrganizations/RecordingSimulatedIdentityDelivery.php
- tests/Unit/Modules/IdentityAndOrganizations/SimulatedIdentityDeliveryTest.php

**Contract handoff proposal:** dispatch one typed immutable request and return one simulated-only immutable receipt. Request fields are purpose (invitation or recovery), opaque nonempty agency reference, synthetic recipient label and correlation reference; validate exact supported purpose and nonempty/control-free identifiers without implicit tenant selection. No email/phone provider destination, live template, credential, invitation/recovery secret or token payload. Receipt echoes purpose/agency/correlation with an unambiguous simulated=true outcome; never “verified”, “accepted”, “activated”, “authenticated” or delivered-to-real-recipient status.

The recording fake is in-memory and deterministic. Record each valid call once in order and return a matching receipt; invalid requests produce no record. Separate fake instances share no state. No logger, filesystem, transport, queue, container boot or provider dependency. Two dispatch calls record two simulations: do not invent durable idempotency/delivery guarantees. No runtime registration of this fake; future wiring needs separate authorization.

**Synthetic tests:** invitation and recovery success; input/receipt correlation and agency preservation; unsupported purpose; blank/invalid references; invalid call produces no record; ordered repeated calls; separate-instance isolation; receipt cannot express proof/activation/authentication; no P1-01 import or dependency. Use synthetic labels only and directly instantiate deterministic code. Review imports and allowed files to substantiate no network/DB/queue/token capabilities; a mocked call-count test alone is insufficient evidence.

**Acceptance / exclusions:** local recording only, explicit simulated receipt and no authority side effects. No live email/SMS, provider credentials, external network, persistence/migration, real invitations/recovery tokens, identity verification, membership acceptance or account activation. Simulation is never evidence of a real recipient's identity.

**Required gates / Done:** focused P1-12 unit file, default isolated SQLite suite, configured PHPStan 5, Pint check-only, Composer validation/platform/advisory, diff/whitespace and Richa cross-review. The test fake is outside current PHPStan source targets, so execute its focused tests and review types/imports explicitly. Do not change analyzer/test configuration just for this slice. No deployment/registration/commit/push/merge.

## Parallel compatibility and exact prerequisite

Candidate paths are disjoint, including test files. Both lanes share only the already agreed M01 ownership and project conventions; neither imports the other's implementation. No common runtime DTO, provider, bootstrap, route, schema/migration or global test setup is needed. Do not invent a shared audit envelope implementation merely for this pure work.

Before edits, freeze the listed M01 namespace, candidate file ownership, opaque-ID rules, selector rejection outcomes and simulated-only request/receipt shape through the two developers' narrow contract handoff. This newly detailed handoff is not evidenced as completed. Each implementation session must verify its own agent instructions. The same-source evidence gap and explicit coding authorization remain recorded in [readiness](phase-1-readiness-checklist.md).

Initial member-only scope excludes registered-client auth, guest grants, account linking, gallery sharing, live delivery, face recognition and unrelated business workflows without removing them from full-product scope. PostgreSQL, future client/platform ADR application and provider/frontend decisions are not prerequisites for these pure slices; they still gate their own dependent implementation.


<details>
<summary>Earlier approval and reconciliation records — preserved history; latest owner-reported approval and affected-work fences above govern</summary>

# Pixera Phase 1 — revised member-first plan

## Latest owner confirmation — 2026-11-28

**Joint owner approval REPORTED AND RECORDED.** The user explicitly confirms that Richa and Brijesh approved the referenced Phase 0.9 final foundation closure and implementation-readiness prompt, and authorizes its permitted activities. This is reported joint-owner evidence supplied in this chat, not independently collected signatures. Do not request repeated approval of those confirmed decisions.

**Evidence binding limitation:** the referenced final closure prompt was not attached to the latest message and was not found among the available attachments. Available earlier prompts are foundation approval preparation and owner-decision reconciliation; neither is silently substituted for the missing final prompt. Its exact approved scope, detailed selections, assignments and authorization conditions cannot yet be verified. Supplying the missing text is an evidence handoff, not a request to approve again. No earlier deferred decision or unresolved technical choice is automatically resolved by this confirmation.

Earlier statements below that joint approval has not been reported are historical as of this confirmation. Outstanding technical/detail evidence remains outstanding. **Closure/readiness assessment: PARTIAL — exact approved artifact unavailable. Application coding is explicitly prohibited during this execution; no Phase 1 start is authorized here.**

See the [latest recorded joint confirmation and readiness evidence](foundation-approval.md#latest-owner-confirmation--2026-11-28). Earlier pending-approval records below are retained as history; do not interpret them as a request for repeated owner approval.

- Reconciled **2026-11-28** from Richa's final directions.
- **PROPOSED technical implementation plan — Brijesh/joint approval PENDING; Phase 1 NOT AUTHORIZED**.
- M01 Identity and Organizations remains owner. Both developers implement separate dependency-safe packages and cross-review; no permanent implementer/reviewer.
- [Current approval proposal](foundation-approval.md) governs latest directions. Prior plan is retained below as history, not an approved allocation or scope.

## Scope and preserved work-item lineage

Initial authentication is for **agency members**, preserving Sanctum first-party sessions/CSRF. Platform administration is a separate selected staff authority whose nonmember execution is gated by ADR-004 reconciliation and safeguard approval. No client authentication is inferred from global user identity compatibility.

Proposed scope, subject to applicable approval and authorization: member identity/context, agencies, onboarding, memberships/employee invitations, custom-role architecture, tenant/resource policies, full audited platform management, audit/history, simulated delivery and negative tests. Registered clients, guest grants, account linking, gallery sharing, live invitation/recovery delivery, face recognition and unrelated business modules are explicitly excluded initially but remain full-product scope.

P1-01–P1-14 identifiers are retained. Material revisions: P1-08 explicitly includes custom roles; P1-11 changes from bounded support to full audited platform administration; P1-12 changes from initial client-identity separation work to simulated-delivery foundation, with its prior client scope deferred to future M01/M02/M06 work. Original detail/assignments remain in the historical plan, not current approval evidence.

## Sequential prerequisite and parallel waves

Before coding, both developers approve the smallest shared contracts: member origin/explicit selection and denial semantics; supported IDs; simulated-delivery input/receipt with a simulated-only marker; audit/correlation envelope; namespace/file ownership and test paths. This is an interface review inside P1-01/P1-12 readiness, not a new foundation phase or permission to scaffold providers.

Then **P1-01 and pure P1-12 may run in parallel**: member-context code must not import delivery or platform authorization; simulated-delivery code must not import member-context implementation, issue tokens or assert identity proof. Names/shared DTOs must be agreed first; neither may concurrently edit provider/bootstrap/routes/Pest configuration.

P1-06 and P1-08 reference shared contracts, not circular runtime dependencies: agree membership facts, permission evaluation and continuity interfaces first; implement the independent policy core before wiring membership mutation Actions to it. No mutual Action/repository recursion is proposed.

After PG and schema/identity contracts are approved, data packages and identity/auth packages can be parallelized by their actual dependencies, not all at once. Confirm an author/reviewer for every shared file before editing; no migrations from either lane before PG verification and exact migration approval.

## Revised 14-item backlog and ownership proposal

R = Richa, B = Brijesh. Every assignment is **PROPOSED, awaiting both developers**. Other developer cross-reviews each package.

| ID / sources | Owner / required dependencies | Current scope and acceptance tests | Proposed implementer → reviewer / files and interfaces | Conflict risk / implementation gate |
| --- | --- | --- | --- | --- |
| P1-01; NFR-001/003/008, ADR-004 | M01; agreed member contract | Non-authorizing immutable member context and fail-closed explicit selection. Pure tests: missing/ambiguous/inactive/foreign evidence; no first-tenant guessing or constructor-as-authority. | R → B; member context/selection files and unit tests only | Freeze names first; no shared provider/DTO edits by other lane. Joint bounded scope/agent loading/authorization required; no PG needed. |
| P1-02; NFR-002/008/011, §3 roles | M01; P1-01 and identity/data contract | Preserve global user compatibility, member-first own identity and safe serialization; client functionality deferred. Validation/privacy negatives. | R → B; User compatibility proposal and identity API input/resource subset | Existing User/factory ownership agreed; identity/privacy/proof approval; PG before schema edits. |
| P1-03; NFR-001/003/005/011, §7 rules 1–2 | M01; P1-01/02 contracts | Agency/membership lifecycle, scoped uniqueness/FKs and protected-admin representation proposal. PG constraint/foreign-role/member tests. | B → R; agency/membership persistence, migrations/factories | One migration ledger and key design; live PG, schema and last-admin model approval first. |
| P1-04; NFR-001/003, ADR-002 | M01; P1-03 use cases | Intent-driven tenant-aware repositories/bindings; no universal CRUD. Repository negatives and query-bound tests. | B → R; membership/invite persistence contracts and implementations | Public interfaces frozen before consumers; provider edits single named author; PG gate. |
| P1-05; NFR-001/002/003/005/011, §9 condition 1 | M01; P1-02–04 | Super Admin agency creation/approval; first eligible AA atomic; unauthorized self-activation denied. Transaction/replay/rollback tests. | B → R; onboarding Actions and focused tests | Platform branch requires applicable ADR/safeguards; proof/activation approved; simulated dispatch is not proof. |
| P1-06; NFR-001/003/008/011, URS-040–043 boundary | M01; P1-03–05 and reviewed role interface | AA creates/invites employee membership; acceptance/suspend/remove with scoped delegation and last-admin checks. Negative/replay/concurrency tests. | B → R; member invitation/lifecycle Actions and tests | Workforce employee business profile remains M05 later; exact onboarding/proof/lifecycle and role model approved; PG gate. |
| P1-07; NFR-002/008/011, ADR-003 | M01; P1-02/03 and approved session/proof policy | Agency-member login/logout/own identity, CSRF/session lifecycle/rate-limit/error behavior. Disabled/revoked/nonmember and session negatives. | R → B; session/auth transport and tests | No client/guest flow; simulated recovery never authenticates. Recovery/proof rules before affected behavior; no live sending. |
| P1-08; NFR-001/003/008/011 | M01; P1-01/03/04/06/07 contracts | Agency custom roles/descriptions, supported permissions, membership-scoped assignments/revocation and tenant context/resource policies. Test foreign role IDs, role-name spoofing, delegation escalation, stale permissions and Admin continuity. | R → B; role-policy/permission evaluation files; B owns membership facts via public contract | Role combinations/inheritance/schema/protected capability rules NOT approved; shared policy boundary freeze, PG for persistence/races. |
| P1-09; NFR-001/002/003, ADR-001–003 | M01; approved implemented subset | Versioned Requests/Resources/thin owner transport for approved member/platform operations. Contract, input, CSRF, status/idempotency and isolation tests. | R → B; route/provider/transport integration, single author per shared file | Existing 134 API inventory unchanged; role/acceptance/recovery/platform transport gaps need controlled contract approval first. |
| P1-10; NFR-008/011, §7 rule 14 | M01; P1-03/06/08 and audit envelope | Auditable identity/member/role/admin outcomes; safe account closure/revocation, original attribution retained. Redaction, historical-integrity and closure tests. | B → R; audit/closure boundaries and tests | One audit interface agreed; no destructive history cascade; privacy/closure/retention rules before real data. |
| P1-11; NFR-001/003/008/011, Q-04 | M01; P1-08/10, platform contract | **Full audited Super Admin agency management**, explicit target and operation, no temporary-support default. Test platform-only designation, target mistakes, sensitive data, audit tamper/denials and last-admin races. | B → R; platform-admin Actions/policies and tests, distinct from member context files | Controlled ADR-004 platform amendment + sensitive-data/audit/continuity safeguards approved; no global tenant filter bypass or impersonation. |
| P1-12; NFR-002/008/011, Q-18 | M01 delivery component; shared minimal receipt contract | Simulated invitation/recovery dispatch contract and test fake/minimal implementation; only synthetic input and simulated-only receipt. Assert no network, real secrets, token issuance, verification/activation or auth-grant effects. | B → R; isolated delivery contract/receipt/test fake and own tests; may start with P1-01 | No dependency on member-context implementation. Both approve interface/file owner; no actual proof or live delivery. Former client work explicitly deferred. |
| P1-13; NFR-001/002/003/008/011 | M01/team; implemented approved slice | Negative role/member/platform/tenant/lifecycle matrix, real PG constraints/races, applicable existing quality gates. Local evidence ≠ production/business acceptance. | R → B; integrated security tests; B supplies reviewed persistence scenarios | Shared test configuration/guards unchanged unless separately approved; PG/migration gates; no early future-module assumptions. |
| P1-14; cross-cutting approved slice | Integration component; reviewed packages | Cross-review, contract/schema consistency, authorized integration and actual hosted CI evidence. No merge authority from this plan. | B → R for proposed integration slice; later slices may rotate | Shared provider/routes/migration ledger assigned for that slice; commit/push/merge and hosted execution separately authorized. |

This allocation makes both developers implement and review; it is not an agreed assignment or permanent division. Preserve richa/brijesh personal branches, development integration, main stability; master/feature duties remain unspecified.

## Proposed custom-role and platform contract effects

Custom roles are agency data; platform authority is a separate protected assignment. Multiple roles per membership are a recommendation for review, not a settled union/deny/inheritance algorithm. Last-active-admin eligibility must be evaluated after every relevant role/permission/membership/account change under a common concurrency boundary. Platform actions carry explicit actor/target origin, not a temporary-support session requirement or an untrusted isAdmin flag.

Existing API-001–011 are not blanket approval for customizable-role CRUD, recipient acceptance, recovery or full platform agency-management transport. The inventory's A membership context cannot simply be reused for a nonmember platform actor. Propose precise transport additions or context changes only through approved API change control; **do not add, remove or relabel the 134 operations in this task**. Future API-117/128 and client/gallery contexts remain deferred. This is a planned contract gap, not reopening verified inventory ownership.

## Recommended first bounded coding task

**P1-01 remains the smallest safe first task**, proposed R author/B reviewer this round, pending both developers. No DB connection, migrations, frontend, external services, actual authentication, authorization grants, automatic selection from untrusted input or real personal data. An object only carries context; it does not establish authorization. Future runtime integration must verify membership/current policies independently.

P1-12's pure simulated-delivery contract/fake is a safe second lane only after both approve the shared contract boundaries and disjoint files. A simulated receipt cannot stand in for recipient verification or invitation acceptance. If interfaces/namespace/file ownership are not agreed, neither lane starts; finish that sequential review first. No new module/provider boilerplate is justified merely to obtain parallelism.

Ready: applicable joint direction/safeguard scope, same-source review/checksum, exact bounded task/criteria, confirmed author/reviewer, actual agent instruction loading and explicit authorization. Pure P1-01/P1-12 do not require PG, client grants, role-combination implementation, frontend choices or benchmark selection. Affected runtime work remains gated.

Done: meaningful positive/negative tests, reviewed diff and contract boundaries, applicable existing quality gates, no source/secret/approval drift, documented remaining gates. Pure-unit success is not runtime tenant/security proof; database behavior needs PostgreSQL evidence.

Richa's directions are received; Brijesh agreement and new technical safeguards remain pending. Foundation approval **PENDING**; implementation authorization **NOT GRANTED**.

<details>
<summary>Earlier Phase 0.9 preparation — historical proposal, superseded where inconsistent with the latest Richa directions</summary>

# Pixera Phase 1 implementation plan

- Prepared: **2026-11-28**; branch richa.
- Status: **PROPOSED — OWNER APPROVAL PENDING**. Phase 1 **NOT READY / NOT AUTHORIZED**.
- Scope: **Identity, Authentication and Multi-Tenancy**, primarily M01 Identity and Organizations.
- Authority: original URS, accepted ADRs, [approval package](foundation-approval.md), existing [roadmap](implementation-roadmap.md), [Ready/Done](definition-of-done.md) and [readiness checklist](phase-1-readiness-checklist.md).

## Baseline and explicit scope fences

NFR-001/002/003/005/008/011, URS §3 roles, §7 rules 1–2 and §9 condition 1 justify the foundation. There is no invented numbered agency-registration requirement. URS-043 supports later assigned employee restrictions, not unrestricted staff business permissions. Client-related URS-015–019/050–061 provide future boundary constraints, not authority to implement CRM/galleries in M01.

Proposed Phase 1 covers global identity, invite/approval-led agency onboarding, organizations/memberships, member authentication, explicit capabilities/policies, checked member tenant selection, audit/support boundaries, versioned API foundation and tenant-safe persistence/tests. Client foundation means reuse of one global principal and explicit denial of tenant access without membership/grant; actual CRM associations and M06 guest/account resource grants remain affected-module work.

Explicit exclusions: business bookings/calendar, finance/referrals/reports, workforce task workflows, media/galleries/selection/biometrics, live provider sending, new frontend packages/screens, mobile apps, generic CRUD repositories/module loaders, subscription/payment gateway/custom domains, production deployment and automatic infrastructure operations. No original acceptance requirement is removed. Support and client-dependent work may be fenced only through actual owner-approved scope; they are not silently deleted from the full plan.

All work items below are **proposals**, with acceptance criteria/test IDs as derived interpretations rather than rewritten original requirements. No model, migration, controller, route, package or module is created by this plan.

## Dependency-aware backlog

Suggested names are proposals requiring each developer's acceptance. R = Richa (richa), B = Brijesh (brijesh); the other reviews shared security contracts.

| Work item / requirement sources | Owner / dependencies | Proposed acceptance criteria and required tests | Approval dependency / implementation gate | Suggested developer |
| --- | --- | --- | --- | --- |
| P1-01 Member context contract and fail-closed selection rules; NFR-001/003/008, ADR-004 | M01; approved actor/tenant contract and standards | Explicit immutable member context; absent/ambiguous/inactive/foreign membership evidence denies selection; one tenant/origin. Pure unit tests exercise allowed memberships and denials. Context construction alone never proves database membership or authorizes a resource. | Joint scope/Q-04/Q-21/standards; explicit member-only Q-05 fence. No I/O, persistence, routes or client grant implementation. | B; R security review |
| P1-02 Global identity compatibility; NFR-002/008/011, URS §3 | M01; P1-01, approved identity data/recovery policy | Preserve existing User compatibility; explicit own-account fields, sensitive serialization and global/member distinction. Unit/feature validation and serialization negatives. | Identity privacy/closure/proof decisions approved; PG verification before any schema work. | R; B review |
| P1-03 Agency and membership persistence; NFR-001/003/005/011, §7 rules 1–2 | M01; P1-01/02, schema review | Non-null tenant ownership, membership uniqueness, matching scoped FKs, explicit lifecycle; global user is not tenant-owned. PostgreSQL repository/constraint tests reject foreign or duplicate links. | Q-03/Q-04/Q-21 and key/lifecycle design approved; live PG + separately approved migrations. | B; R schema review |
| P1-04 Intent-driven repositories/bindings; NFR-001/003, ADR-002 | M01; P1-03 | Only meaningful access/invite/member queries, tenant scope explicit, typed results and bounded pagination/eager loading where needed. No universal BaseRepository or exposed query builder. PostgreSQL repository negatives and query count cases. | Actual use cases/contracts approved; no forwarding-only wrappers. PG gate. | B; R review |
| P1-05 Atomic onboarding and first Admin; NFR-001/002/003/005/011, §9 condition 1 | M01; P1-02–04 | Agency and first eligible Admin commit together, failure leaves neither partial state; invite ownership and platform onboarding capability verified. Feature/API, transaction rollback, replay/expiry and PG concurrent uniqueness tests. | Q-03 recipient proof/activation/recovery approved; no public agency self-registration. | B; R review |
| P1-06 Membership invitation/acceptance/lifecycle; NFR-001/003/008/011, URS-043 boundary | M01; P1-03–05 | Exact recipient/invite, expiry/revocation/one-use behavior, explicit suspend/remove/reactivate; cannot escalate roles or remove final eligible Admin. API validation/authorization/replay and PG last-admin race tests. | Detailed Q-03/Q-04 policy, proof/lifetime/privacy approved; actual delivery under Q-14/Q-15/Q-18 or approved fakes only. | B; R lifecycle review |
| P1-07 Sanctum member login/logout/own identity; NFR-002/008/011, ADR-003 | M01; P1-02/03, approved session/proof policy | First-party cookie session with CSRF and session rotation; logout invalidation, generic failure responses/rate limits, safe own-account response. Feature/API tests include missing CSRF, disabled account, enumeration and session replay. | Q-04/Q-05 member session/recovery details and privacy approved; browser deployment assumptions documented; no automatic client tenant access. | R; B security review |
| P1-08 Capability policies and checked tenant resolution/switch; NFR-001/003/008, ADR-004 | M01; P1-01/03/06/07 | Every member tenant request rechecks membership, agency state and capability; forged IDs/foreign nested IDs deny; no cross-cookie permission union. Feature/API negatives, repository boundaries and stale/cache context tests. | Minimum matrix and suspension/revocation policy approved; PG tests for persistence behavior. | B context + R policies; one agreed file owner each |
| P1-09 Versioned identity/member API transport; NFR-001/002/003, ADR-001–003 | M01; P1-05–08, existing API inventory | Map only approved existing proposed operations to /api/v1; thin controllers, Requests/Resources, owner Actions/transactions, consistent JSON/401/403/404/409/422/429, idempotency for approved mutations. API contract/validation/tenant tests. | Review exact endpoint subset and backward compatibility; do not expand the 134-operation inventory implicitly. | R; B contract review |
| P1-10 Minimum identity audit and closure/recovery boundary; NFR-008/011, §7 rule 14 | M01 audit stewardship; P1-03/06–08 | Relevant identity/member/support changes attributable; no credentials/proofs logged; suspension revokes access without cascading historical ownership. Audit/redaction, privacy and revocation tests. | Q-12/Q-20 purposes/access/retention/closure decisions for real data; do not implement destructive account deletion from a proposal. | R; B review |
| P1-11 Audited support workflow; NFR-001/003/008/011, Q-04 | M01; P1-08/10 | Explicit actor/tenant/purpose/approved capability/time scope, no self-approval or silent impersonation; fail closed without valid scope/audit. Negative cross-tenant/escalation/expired support tests. | Controlled ADR-004 support reconciliation and exact approver, expiry, read/write, emergency and revocation rules approved. Until then deny tenant support and retain this item gated, not implemented bypass. | R; B approval-flow review |
| P1-12 Client identity separation contract; NFR-001/002/008, URS-015–019/052–061 | M01 principal boundary; future M02/M06 collaborators | One principal can later be linked to multiple agencies without listing/reading them from contact matching or login; own identity only. Tests prove nonmember denial and no implicit association/resource rights. | Q-05/ADR-004/source-link reconciliation before client authorization/schema. Detailed account linking, recovery and public client registration are separately gated; no M02/M06 scaffold. | R; B review |
| P1-13 Security/concurrency integration acceptance; NFR-001/002/003/008/011 | M01; implemented P1 subset | Negative matrix across user/tenant/role/lifecycle/origin; real PostgreSQL constraints/concurrency; storage/provider fakes where relevant; no SQLite-only compatibility claim. Fresh Pest/PHPStan/Pint/Composer and applicable export gates. | Approved acceptance cases, verified PG and authorized migration scope; no release/hosted claim from local pass. | Both; peer independent review |
| P1-14 Authorized integration handoff; all above cross-cutting | M01/team; completed approved slice | Reviewed contracts/migrations/diff, actual agent-loading evidence, task documentation and authorized hosted CI snapshot. Allocation/review recorded; no missing gated work labelled complete. | Separate commit/push/PR/merge authorization; hosted CI before relying on hosted integration gates. | Jointly assigned, not accepted here |

Sequence: approve/fence scope → P1-01 pure contract → identity/schema/repositories → atomic onboarding/membership → session/policies/tenant APIs → audit/recovery/support and approved client-boundary work → negative/concurrency acceptance → authorized integration. Identity/session and membership work can proceed in parallel only after shared schema/contract review. Support/client-dependent items remain visibly blocked if their decisions are deferred; partial slice completion is not whole Phase 1 completion.

## Proposed ownership and conflict prevention

### API coverage gaps requiring controlled contract review

Current M01 inventory covers API-001–011 plus future client registration/status API-117/128. API-010 is an AA-authorized membership invitation/grant operation, not an independently documented nonmember invitation-acceptance endpoint. Explicit account recovery and tenant-support consent/session endpoints are also not fully specified. Do not repurpose an AA-only route for unauthenticated acceptance, bypass its policy or silently add operations. Resolve the needed transport/proof contracts through approved API change control before P1-06/07/11 transport work; keep the current 134-operation source inventory unchanged in this preparation task. This is a pending design-detail gap, not a reopening of verified single-owner inventory correctness.

Member tenant switching can be proposed as choosing another explicitly agency-scoped request after membership verification on every request; it need not create a new mutable global tenant-switch endpoint. If persistent server-side selection is desired, approve its multi-tab/session/cache semantics and API contract first. Client resource selection remains a distinct, gated M06 grant operation. API-008 branding/settings breadth is not authorization to implement Q-17 in Phase 1.

### Responsibility allocation

| Area / shared files | Proposed author / reviewer | Coordination rule |
| --- | --- | --- |
| Identity/session, Requests/Resources and own-account APIs | Richa / Brijesh | Preserve global User compatibility; no implicit CRM/user merge |
| Agencies/memberships/repositories and verified member context | Brijesh / Richa | Public MembershipAccess/context contract agreed before consumers |
| Policies/support/audit | Richa policies, Brijesh membership facts; peer review | Name one owner per file/Action; no generic platform bypass |
| Migrations and factories | Brijesh drafts, both review; names/timestamps reserved together | One ordered migration ledger; no duplicate relation ownership or unapproved user key changes |
| API contracts and module provider/route registration | Richa coordinates transport; Brijesh reviews tenant/lifecycle | Agree endpoint subset, provider bindings and load order before editing shared files |
| tests/Pest.php, tests/TestCase.php, PG guards/XML, CI, Composer | No concurrent edits; named integrator per approved task | Existing safeguards/config remain unless explicitly authorized; no dependency changes by implication |

Richa stays on richa, Brijesh on brijesh; reviewed integration through development, stable releases through main. master/feature retain unspecified responsibilities. No assignment, branch integration or code ownership is accepted on Brijesh's behalf. Freeze shared interfaces, nominate author/reviewer in task approval, coordinate schema diffs, and independently run the task's relevant checks before any separately authorized merge.

## Definition of Ready and Done

Ready: original IDs and derived criteria identified; joint task scope, actor/capability/lifecycle and dependent decisions approved or explicitly fenced; schema/API/public interfaces and file owner/reviewer agreed; applicable privacy/PG/tooling/agent checks passed; test isolation and negative cases specified. For P1-01 only, no PostgreSQL operation or real personal data is needed. Readiness is evidence per task, not the mere existence of this plan.

Done: implemented exactly the authorized behavior with meaningful positive/negative tests; PostgreSQL evidence for PG-dependent behavior; applicable quality gates pass; thin transport/domain repositories and tenant/audit boundaries reviewed; docs/traceability updated; no unrelated edits, secrets or invented decisions; unresolved/deferred items still explicit. Hosted/production/backup/provider claims need actual separate evidence. Follow existing Ready/Done rather than creating a second testing standard.

## Recommended first bounded coding task

**P1-01 only — member-context contract and fail-closed selection rules**, proposed Brijesh author/Richa reviewer. Approve exact identifier/actor/membership-evidence input and denial outcomes first. Implement only the smallest M01 value/selection boundary and pure Pest tests for absent, ambiguous, inactive, foreign and permitted member contexts. No generic repository/service framework, HTTP routes/controllers, persistence/migrations, actual authentication, client linking/grants, frontend or external integrations.

This is a **non-authorizing pure contract**: it cannot prove current database membership or tenant isolation by itself, and must not be wired as runtime authorization until P1-03/08 provide checked persistence/policy integration. Pure tests are not live security proof. Alternative: wait for all database readiness gates and start P1-02/03 as one approved slice. Owners must explicitly choose/authorize the bounded task; elapsed time or this recommendation is not permission.

Final task authorization: Richa **PENDING**; Brijesh **PENDING**; exact scope/criteria/reference **blank**; dependencies cleared **PENDING**; implementation start **NOT AUTHORIZED**.

</details>

</details>

## Agency administration implementation milestone — 2026-12-03

Owner-authorized extension: Richa implements the M01 portions of P1-03/04/05/06/08/09/10/12/13/14 needed for agency settings, pending employee/invitation lifecycle, private logo storage, customizable tenant roles, capability enforcement and associated Vue pages. No complete P1-06/P1-12/Phase 1 acceptance is claimed: real delivery, recipient proof, acceptance/activation, PostgreSQL concurrency verification and independent Antigravity review remain gated.

The existing original requirements/ADRs, nine-module design and historical 134-operation proposed inventory are preserved. Newly authorized runtime administration routes are documented separately in [the implementation record](agency-administration.md), without representing future modules as implemented. Current agency memberships are identity administration; payroll/assignments and other Workforce business behavior remain excluded.

## Employee onboarding and recovery source milestone — 2026-12-03

Richa has implemented the authorized M01 source for employee-controlled activation, explicit existing/new identity invitation consumption, native password-broker recovery, signed one-use verification, encrypted asynchronous SMTP delivery and associated monochrome Vue pages/security tests. This advances applicable P1-06/07/09/10/12/13/14 source, not complete Phase 1 operational acceptance.

The owner chose to leave PostgreSQL schema unchanged; the incremental migration is source only and lifecycle/proof/external-sending runtime gates remain off. Manual browser testing is deferred without blocking source work. No live SMTP/provider approval, independent review, PostgreSQL concurrency evidence or final release acceptance is inferred. [Current source/gates](identity-runtime-activation.md#employee-onboarding-and-recovery-source-milestone--2026-12-03).

## P1-11 platform source milestone — 2026-12-03

Richa implemented bounded platform authority/bootstrap/authentication, agency/member management, settings/audit and Vue source with isolated regression coverage. Live schema, first-admin creation, identity-proof eligibility and activation remain separate operational gates. P1-11 is not finally accepted until independent review and applicable runtime/PG checks pass. Additional administrator management/impersonation/global account management are not authorized by bootstrap. [Exact scope, APIs and gates](platform-administration.md).
