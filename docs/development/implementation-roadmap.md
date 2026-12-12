# Pixera conditional implementation baseline and roadmap

Final Phase 0.9 owner report (2026-11-28): Richa confirms Brijesh accepted the 15-item checklist and unchanged six-Richa/eight-Brijesh allocation, with reciprocal review. [Current approval evidence](foundation-approval.md#final-joint-approval-evidence) supersedes earlier pending-only allocation/checklist statements. Exact bounded contracts, actual agent/source evidence and separate coding authorization remain fenced; PostgreSQL remains approval=no and database-dependent work is deferred. No merge/publication or business-detail approval is inferred.

Latest Phase 0.9 reconciliation (2026-11-28): [Richa directions](foundation-approval.md) select customizable agency roles, full audited platform management, member-only initial auth, simulated delivery and parallel cross-review. [P1-01 and pure P1-12](phase-1-implementation-plan.md) may be proposed as disjoint lanes only after shared contracts and actual author/reviewer agreement. Earlier allocation/support/client-first assumptions below are historical where inconsistent. Technical Phase 0.8 closure remains complete; Brijesh/joint approval and implementation authorization remain PENDING.

Status: **PHASE 0.4 — OWNER DIRECTIONS RECORDED, ARCHITECTURE RECONCILED, PENDING JOINT APPROVAL**. No implementation authorization is granted.

Authority: [addendum v1.0](../requirements/urs-addendum-v1.0.md), [21-decision register](../requirements/decision-register.md) and unchanged [accepted ADRs](../architecture/decisions/README.md). Richa selected 11 directions; ten module decisions are DEFERRED — NOT APPROVED. Brijesh/joint acceptance, module detail and allocations remain pending. P0/P1 priorities are planning proposals.

## Current delivery update — 2026-12-09

The owner authorized the bounded manual [Payments and Receipts module](payments-module.md), its existing-module connections and scoped local activation. Source and isolated regression evidence are recorded there. Live activation remains blocked by full central-backup read access; authenticated Payments browser verification is outstanding. Razorpay, WhatsApp, full Cash Book, GST invoicing and broader unapproved financial policies remain outside this task. This update does not erase the historical full-product requirement baseline below.

Partners and AI Tokens are removed from the current sidebar and active development roadmap. Their Coming Soon navigation placeholders are removed; existing AI functionality and historical records/requirements are preserved. Events remains the visible business name.

## Full product acceptance and future scope

All **100 functional + 12 non-functional requirements** remain the full acceptance baseline with unchanged IDs/wording in [traceability](../requirements/requirement-traceability.md). Development may be phased; no production-release exclusions, pilot waiver or silent omission is approved. Face recognition/referrals remain current obligations. R1–R4 may be a development demonstration only; it is not full URS acceptance or an approved production pilot.

Future §8 enhancements remain custom agency domains, subscription plans, online quotation acceptance, digital contracts/signatures, online payment gateway, advanced financial reporting, automated photo categorization, AI-assisted selection, mobile application and advanced website builder. No implementation commitment/promotion is made for these.

## Dependency-aware milestones and proposed allocation

Every row is a **conditional candidate**, not an approved task assignment. richa and brijesh allocations require their review plus Product Owner/Development Lead agreement. Agree public contracts before parallel changes; no concurrent uncoordinated schema/contract ownership.

| Milestone | Conditional deliverables | Minimum decision/dependency gate | Proposed richa tasks | Proposed brijesh tasks | Required acceptance evidence |
| --- | --- | --- | --- | --- | --- |
| R0 | Joint review, controlled source/addendum governance, decisions/deferrals and conditional contract review | Actual joint evidence for selected directions and explicit unresolved-detail fences; resolve foundation blockers; separately authorize Phase 0.5/Phase 1 | ADR/tenant/identity/finance/security review | UX/media/workflow/integration review | Named approvals with scope/date; no inferred signature or implementation acceptance |
| R1 | Member-first identity/session/CSRF, Super Admin-led agency onboarding, membership lifecycle, custom agency roles, protected Admin continuity, audited platform management and simulated delivery | Applicable joint approvals; role/proof/privacy rules before affected implementation; ADR-004 platform amendment before nonmember management; verified PostgreSQL before DB work | Proposed member-context/auth/role-policy work and cross-review of other packages; see current 14-item plan | Proposed agency/membership/audit/platform/simulated-delivery packages and reciprocal review; assignments require both developers | Bounded P1-01 plus pure P1-12 may run in parallel after shared contracts/authorization; later tenant/role/session/concurrency negatives require applicable gates. Future client/grant/link/gallery functionality remains full-scope R4 work. |
| R2 | CRM clients/enquiries/public intake; Bookings/calendar/holds; Workforce profiles; Finance catalog/versioned quotation core; admin-enquiry notification core; defined early counts | Q-06 lifecycle/time/conflicts; Q-07 exact money/catalog/quote; Q-08 early metrics; Q-14/Q-15/Q-18 enquiry-delivery subset. Agree BookingContext/QuoteSnapshot before dependent booking acceptance | Booking/assignment contracts and Finance quote snapshots/arithmetic, then early report facts | CRM/public intake, staff profiles, verified tenant routing and approved-channel admin notification | Conversion/idempotency/quote/scheduling and role/tenant negatives; URS-094 needs actual approved delivery, not just enqueue |
| R3 | Payments/expenses/history, editing/revisions, private receipt/editor upload core, full WhatsApp/template/language behavior | Q-07 formulas/rounding/history; Q-09 editing states; Q-13 upload acceptance; Q-14 retries/uncertainty; Q-15 fallback; Q-18 providers/account binding; Q-12/Q-20 storage/retention/audit rules | Finance calculations/history/transaction tests and reviewed parent constraints | Editing/upload/Communications owner workflows and provider/storage fakes | Exact financial and concurrency tests; private immutable bytes, uncertain delivery and callback replay tests; live accounts separately approved |
| R4 | Galleries, both guest and registered resource access, expiry/watermarks/downloads, selection/branding, defined current reports | Q-05 proof/linking/recipient/permissions and ADR-004 clarification; Q-08 reports; Q-09 selection; Q-13 delivery; Q-17 branding; Q-12 media/privacy. No contact-match linking or implicit membership | Identity/resource grant and financial-report reconciliation review; isolation/constraints | Gallery/selection/branding/report APIs and Vue UX under reviewed contracts | Same-login multi-agency negative tests, same-gallery different-subject denial, link replay/revocation/unlink, no limit reset/history transfer, no expiry deletion of originals |
| R5A | Provider-neutral benchmark protocol/harness and evaluation candidates | Joint Q-10 interpretation; Q-11 methodology/dataset/thresholds; Q-12 consent/legal/retention; Q-18 region/account; commercial rights/evaluation resources. No production provider needed first | Privacy/access/provenance/deletion contracts and evaluation isolation review | Reproducible AWS/licensed-Python adapter/harness work after authorization | Fair detection/matching/quality/false-match/performance/scalability/privacy/cost/license evidence; either/both candidates may fail |
| R5B | Approved provider integration and consented gallery-scoped production face workflows | R4 authorization; reviewed R5A results; signed product/security/privacy/licensing/operational production selection; approved deletion/no-match UX | Consent/lifecycle/authorization and provider deletion tests | Selected adapter integration/UI behavior after approval | Scoped results/bytes/selection eligibility; generation fencing and late-artifact cleanup; no unapproved real-face processing |
| R6 | Referral rewards/history, full reconciliation, load/browser/restore/security acceptance across all current requirements | Q-16 attribution/calculation/redemption; all applicable Q-19 targets and Q-20 recovery/audit values/evidence; remaining module/detail approvals | Finance/referral/audit/concurrency and cross-tenant acceptance review | Referral/report UX and integration/browser/load evidence assembly | All 112 mapped criteria reviewed and evidenced; required integrations tested; no critical security/isolation defects; no claim from planned tests alone |

R5 is the parent milestone split into R5A evaluation and R5B production integration; existing traceability references to R5 cover both gated stages.

Q-06/Q-07/Q-09/Q-13/Q-14/Q-15/Q-16 details can affect earlier shared schema, upload ports, enquiry inputs and notification contracts. Deferral is safe only while dependent behavior remains unimplemented and interfaces explicitly provisional. Do not freeze assumptions into R1/R2 DTOs or schemas. WF-04 is synchronized to R2 quotation capability. Financial receipts/editor uploads need the R3 Media core before full R4 galleries.

## Foundation-level candidates versus blocked business decisions

Candidates for later authorization are security/context/transport design, scoped contract tests/fakes, approved session/CSRF/onboarding/membership behavior, audit boundaries and neutral adapters. High-level direction selection alone does not authorize any of them.

Q-04 detailed capability/field/lifecycle matrix and Q-05 proof/linking/recipient/revocation rules still block affected foundation implementation. Registered-client resource access without membership conflicts with literal ADR-004 wording; joint-owner/Development Lead controlled ADR clarification/revision is required before those contracts/schema are finalized. Exact client global identity and agency-owned resource isolation must not be substituted with automatic email/phone matching or staff memberships.

Q-06–09/11/13–17 remain DEFERRED — NOT APPROVED; selected Q-12/18/19/20/21 still have pending details. See the [per-decision gates and owners](../requirements/decision-register.md#deferred-module-decisions). No unapproved business values are safe defaults.

## PostgreSQL, privacy, provider and operations prerequisites

- **PostgreSQL verification required:** live TLS/identity/role/privilege/isolation checks and valid private credentials before approval. Preserve APPROVED=no and existing guard. PostgreSQL-dependent migrations, FK/index/constraint/query/concurrency tests need separate authorized isolated infrastructure. No migration or database action occurs in this phase.
- **Privacy approval required:** actual purposes, consent text, retention/legal/deletion timeline, data categories and recovery/deletion interactions before relevant storage or processing. No biometric processing before applicable approval, including evaluation data.
- **Provider approval required:** Q-18 ownership/region/destination/credential arrangements before live sending/storage; Q-11/Q-12/license review before face evaluation; benchmark evidence before production provider selection. No installation/provisioning is implied.
- **Operations evidence required:** target table signoff, actual backup/restore/audit implementation and verification, hosted CI, load/browser acceptance and alerts/responsible owners. None is certified by documentation or local security-foundation history.

## Phase 1 entry gate

All boxes remain unchecked; this is a checklist, not approval evidence.

- [ ] Record joint-owner review of addendum v1.0 and all selected directions, with actual names, date and scope; retain the original source/checksum and accepted ADRs.
- [ ] Confirm all 112 requirements remain acceptance scope, phased priorities and critical test set; no implied production exclusions.
- [ ] Approve the detailed onboarding/member/role/support/last-admin policy for the first authorized work.
- [ ] Resolve or explicitly fence Q-05 verification/linking/recipient/permissions; jointly clarify original URS §7 authorized-link provenance and complete controlled ADR-004 reconciliation before registered-client authorization/schema is finalized.
- [ ] Approve baseline privacy/access/retention/audit responsibilities; name remaining Q-12/Q-20 detail gates before affected data handling.
- [ ] Review account ownership/credential boundaries for platform and agency integrations; actual providers remain separately gated.
- [ ] Approve applicable foundation acceptance definitions/reference environment and resource assumptions; numerical NFR/backup values stay pending until individually signed.
- [ ] Give each deferred detail a named responsible owner, latest milestone, dependent-interface fence and prohibited implementation scope.
- [ ] Review nine module boundaries/public contracts and proposed richa/brijesh allocation; no allocation is accepted by this checklist.
- [ ] Verify safe PostgreSQL infrastructure before any database-dependent work; otherwise keep such work blocked with APPROVED=no.
- [ ] Separately authorize Phase 0.5, then the exact Phase 1 task scope; phase naming or high-level selections do not authorize coding.
- [ ] Retain CI/secrets/export safeguards and define actual per-task test/evidence gates without claiming hosted or production checks already ran.

## Independent audit correction gate

The [independent audit](foundation-audit.md) remains immutable evidence; [corrections](foundation-audit-corrections.md) record technical changes, provisional design clarifications, residual risks and pending re-audit. Corrected scripts/dependencies do not approve their own corrections or any owner decision. Recheck callback correlation, historical attribution, allowance ownership, single API owners and async completion contracts before affected schema/API work. Joint approval, Q-05/ADR-004/source-link, Q-10, role/privacy/target/frontend/PostgreSQL/hosted-CI/agent-loading gates remain explicit. Shared-source publication/access verification and historical exposure assessment are still pending external actions, not completed engineering checks.

## Closure recommendation

### Phase 0.9 approval package navigation

The [final focused independent verification](foundation-audit-final-verification.md) closes the applicable Phase 0.8 local technical corrections; do not repeat that audit merely to prepare approvals. The [foundation approval package](foundation-approval.md), [bounded Phase 1 plan](phase-1-implementation-plan.md) and [readiness checklist](phase-1-readiness-checklist.md) now provide the proposed owner questions, exact ADR-004 amendment text, task allocation and technical gates. They preserve this roadmap and all 21 decision statuses; they do not approve the addendum, amend an ADR or authorize implementation. Joint foundation acceptance remains PENDING and Phase 1 remains NOT READY / NOT AUTHORIZED. The earlier Phase 0.4 closure recommendation below remains its historical/approval boundary.

Close this documentation reconciliation as **PHASE 0.4 — OWNER DIRECTIONS RECORDED, ARCHITECTURE RECONCILED, PENDING JOINT APPROVAL**. Do not close Phase 0.4 as fully approved. Obtain joint-owner/Development Lead review and resolve or explicitly gate foundation blockers before any later phase. Existing application code, infrastructure identifiers, private profiles and safeguards remain unchanged; no implementation, migrations, provisioning, benchmark, dependency, commit, push or merge occurs.
