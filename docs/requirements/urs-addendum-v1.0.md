# Pixera URS addendum v1.0

- Addendum version: **1.0**, recorded 2026-11-25.
- Status: **PENDING JOINT APPROVAL**; Richa's owner directions are recorded, detailed designs remain conditional.
- Original: URS **v1.0 Draft**, undated and unsigned; [source provenance](urs-analysis.md#1-source-identity-provenance-and-authority).
- Original source: [unaltered attachment](<C:/Users/Admin/.codex/attachments/9e044b43-cddf-4c28-9a42-b46fd10d1b7f/Pasted text.txt>).
- Original SHA-256: `DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B`.
- Authority evidence: Richa's user instruction “Pixera Phase 0.4.11 — Owner Decisions, Architecture Reconciliation and Final Foundation Baseline” in this conversation. This is evidence of her selections, not a fabricated signature or approval by Brijesh.
- Original [URS.md](URS.md) remains an empty repository placeholder; this addendum does not replace or populate it. Q-01 canonical source publication/joint governance remains pending.

## Authority and change control

The original 100 functional and 12 non-functional IDs and their wording are unchanged. No new original requirement IDs are created. Exact text remains in [traceability](requirement-traceability.md) and the original attachment. This addendum records owner-selected directions, separate from accepted ADRs and from implementation approval.

**Accepted ADRs** remain accepted and unedited. **OWNER DIRECTION SELECTED** means Richa selected a high-level direction. **CONDITIONAL** means dependent choices or ADR reconciliation still prevent final adoption. **PENDING JOINT APPROVAL** means no joint approval evidence exists. **DEFERRED — NOT APPROVED** means the affected behavior must not be implemented from examples. **APPROVED** is reserved for a specifically evidenced approval and scope; no Q decision or numerical target is marked jointly APPROVED here.

Richa's selections establish exactly **11 decision directions**; exactly **10 decisions are deferred**. Q-05 remains one custom decision, regardless of how many capabilities it includes. Brijesh has not approved this addendum, module boundaries, developer allocation or outstanding details. There is no joint product/production acceptance and no permission to start Phase 0.5 or Phase 1.

## Richa's owner-selected directions

### Q-01 — Source governance

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** URS-001–URS-100; NFR-001–NFR-012; source metadata and §10 (no numbered source-governance requirement).

**Selected direction:** Preserve original URS v1.0 Draft and all 112 IDs/wording; maintain clarifications through a controlled, versioned addendum.

**Pending details:** Named joint approvers, canonical publication and joint addendum acceptance.

### Q-02 — Release priorities and critical acceptance

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** URS-001–URS-100; NFR-001–NFR-012; §2/§8/§9.

**Selected direction:** All 100 functional and 12 non-functional requirements remain the full product acceptance baseline. Phased development is permitted; no production release exclusions are approved.

**Pending details:** Detailed priorities, critical acceptance set, schedules and joint acceptance.

### Q-03 — Agency registration and first admin

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** NFR-001/002/003/005/011; §3; §7 rules 1–2; §9 condition 1. No invented URS registration ID.

**Selected direction:** Invitation and approval-led initial agency onboarding; create the agency and first eligible Agency Admin atomically. Public self-registration is not initially authorized.

**Pending details:** Invitation verification, activation/recovery/deactivation and lifecycle details.

### Q-04 — Roles, platform powers and memberships

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** URS-005–URS-012; URS-015–URS-019; URS-040–URS-052; URS-054–URS-055; URS-091–URS-095; NFR-001; NFR-003

**Selected direction:** Explicit role capabilities, tenant memberships, assignment restrictions and audited administrative support; no unrestricted administrator bypass; preserve the last eligible Agency Admin.

**Pending details:** Detailed capability/field/assignment matrix and joint owner review.

### Q-05 — Browser/client identity and gallery grants

**Selection:** CUSTOM — guest + registered client. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** URS-015–URS-019; URS-050–URS-055; URS-062–URS-067; URS-069–URS-071; URS-087–URS-090; NFR-001–NFR-002; NFR-008; NFR-012

**Selected direction:** Support secure constrained gallery guests without mandatory registration and registered clients with persistent authenticated access. Use one Pixera client identity across agencies with explicit tenant-scoped resources, Sanctum first-party sessions/CSRF where appropriate, separate guest semantics, expiring/revocable limited grants, stable recipients and auditability. Registration/linking never grants access solely through matching email or telephone.

**Pending details:** Exact guest verification, account linking, recipient proof, grant creation/expiry/revocation relationships and resource permissions. This is not historical Option C (browser bearer tokens).

### Q-10 — Python service versus ADR-005 benchmark

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** URS-053; URS-056–URS-061; §6 Python interface row; ADR-005.

**Selected direction:** Interpret Python as a commercially licensed self-hosted benchmark candidate and optional service boundary, not a mandatory production provider. Compare AWS Rekognition and commercially licensed self-hosted Python solutions through provider-neutral Laravel ports; select production only after approved accuracy, privacy, residency, performance, scalability, cost and licensing evaluation.

**Pending details:** Joint owner approval of this addendum interpretation; Q-11 protocol/thresholds/dataset and Q-12 privacy approvals. No production provider is approved.

### Q-12 — Consent, deletion and retention

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** URS-053; URS-056–URS-061; URS-067–URS-071; NFR-007–NFR-008; NFR-011; §7 rules 11/13; NFR-008; URS-071.

**Selected direction:** Separate policies for media, biometrics, financial records, audit logs and backups; support consent, withdrawal, deletion, lifecycle controls and applicable provider deletion.

**Pending details:** Retention periods, consent wording, legal obligations/jurisdictions and deletion timelines. No biometric processing before applicable privacy approvals.

### Q-18 — Integration contracts and account ownership

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** URS-013–URS-014; URS-020–URS-023; URS-034; URS-072–URS-076; URS-091–URS-095; §6 integrations; NFR-008/012.

**Selected direction:** Support both platform-owned and agency-owned integrations with explicit ownership, authorized configuration, tenant isolation, secure credential management, controlled adapters and tenant-bound destinations.

**Pending details:** Actual providers, regions, triggers, credentials and account ownership arrangements; no provider selected or configured.

### Q-19 — Measurable NFR and capacity targets

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** NFR-001–NFR-012 (measurable-target review); URS-001–004/096–100 (report latency/freshness).

**Selected direction:** Retain measurable candidate NFR targets only as a discussion baseline, with a separate target approval table.

**Pending details:** Every numerical performance/availability/capacity/scalability and other target remains unapproved and unachieved.

### Q-20 — Backup, recovery and audit coverage

**Selection:** A. **Status:** OWNER DIRECTION SELECTED; PENDING JOINT APPROVAL.

**Related original IDs:** NFR-007; NFR-011; §7 rule 14; Q-07/Q-12 retention dependencies.

**Selected direction:** Require explicit backup coverage, recovery policies, restore verification, audit-event catalogues and operational responsibilities.

**Pending details:** RPO, RTO, frequencies, retention/audit-retention values and actual operational capability/evidence; no backup/recovery implementation or verification claimed.

### Q-21 — Architecture detail and delivery ownership

**Selection:** A — conditional. **Status:** OWNER DIRECTION SELECTED / CONDITIONAL; PENDING JOINT APPROVAL.

**Related original IDs:** URS-001–URS-100; NFR-001–NFR-012 (cross-cutting design impact); ADR-001–004.

**Selected direction:** Retain nine proposed modules and accepted ADRs: Identity and Organizations, CRM, Bookings, Finance, Workforce, Media and Galleries, Face Recognition, Communications, Reporting. Preserve Laravel 13 API-first modular monolith, domain repositories/Eloquent, same-repository Vue, Sanctum and shared PostgreSQL tenant architecture.

**Pending details:** Module boundaries, implementation details and richa/brijesh allocation remain conditional on dependent decisions and joint owner review.

## Q-05 custom clarification and ADR-004 reconciliation gate

Q-05 combines **guest and registered-client access**. It is **not historical Option C**, which meant browser bearer tokens. Staff/member access requires valid agency membership; registered clients use the same global Pixera login identity across agencies but gain only explicitly issued agency/gallery/recipient-scoped resource permissions. Agency-owned CRM clients remain separate records. No email/telephone match, registration, identity link or staff session automatically creates client access or an agency membership.

Proposed conceptual mechanism: M01 global users/login; M02 audited client_identity_links; M06 stable gallery_subjects plus guest gallery_grants and registered client_resource_grants. The last two are distinct authorization records. Both resolve a common tenant/gallery/subject context with mode/permission/expiry/revocation checks. Exact verification, linking proof, reauthentication, entitlement issuance, unlink/revocation propagation and recipient multiplicity remain provisional. Persistent account access means access survives a session restart while its explicit entitlement remains valid; it never bypasses gallery expiry or revocation.

**Open ADR-004 compatibility issue:** the accepted record literally says each authenticated tenant-scoped request resolves agency through valid memberships. Registered-client resource entitlements without memberships differ from that literal rule. The proposed clarification is to distinguish member administration from client resource access, retaining shared PostgreSQL, explicit tenant scope and isolation. This addendum does not override that ADR. Q-05/Q-21 require joint-owner and Development Lead review and a separately authorized controlled ADR clarification/revision before registered-client authorization is finalized or implemented. Until then account-resource endpoints/schema remain provisional; no membership bypass is enabled.

**Original gallery-link rule:** URS §7 rule 8 says clients access galleries only through authorized links. The proposed account grant represents an explicitly authorized sharing relationship, not access to arbitrary galleries merely by login. Q-05 joint review must clarify whether link proof is required at grant issuance, each access, or through an equivalent approved persistent sharing reference. Preserve link/recipient provenance and do not silently treat registration or an account-grant endpoint as a waiver of this original rule. The persistent account flow remains provisional until this source interpretation is recorded jointly.

## Q-10 interpretation and ADR-005

URS §6 names “Python Face Recognition Service”; this wording is preserved. Richa selects the interpretation that Python is a commercially licensed self-hosted **benchmark candidate and optional service boundary**, not a mandatory production provider. The interpretation is **pending joint owner approval**, rather than silently rewriting the source.

[ADR-005](../architecture/decisions/ADR-005-face-recognition-provider-benchmark.md) is unchanged: compare AWS Rekognition with commercially licensed self-hosted Python solutions through provider-independent Laravel ports; approve evaluation and review evidence before choosing production. This clarifies Richa's direction while preserving the joint approval gate. Q-11 methodology/datasets/thresholds and Q-12 privacy/legal/consent/deletion approvals remain required before processing. No benchmark, model download, AWS provisioning or production-provider selection is performed or approved here.

## Deferred decisions and implementation fences

| Decision / related original IDs | Unresolved business question | Affected modules / dependencies | Required approval milestone / earlier impact | Restrictions until approval | Responsible decision owners |
| --- | --- | --- | --- | --- | --- |
| Q-06; URS-005–URS-012; URS-014; URS-020–URS-023 | How do bookings move between statuses, what happens when a hold expires, and may staff have overlapping assignments? Statuses, configurable holds and event/function assignments are explicit, but transitions, time zones, expiry outcomes and conflict rules are not. | M03 Bookings; M02 conversion, M05 staffing, M08 reminders | Before R2 booking/calendar/conversion/assignment code; employee/calendar assumptions may affect R1 shared contracts. | No status transitions, hold expiry, overlap prevention/override or configurable event types implemented from examples. | Product Owner and Development Lead; actual named joint signatories still pending. |
| Q-07; URS-024–URS-039; URS-082–URS-086 | How are quotations, received/pending balances and corrections calculated, and which financial history must remain? The URS requires calculations and historical prices but does not specify currency, rounding, effective quotation, overpayments, cancellation adjustments or retention. | M04 Finance; M03 booking quotation, M02 referrals, M09 reports | Before R2 catalog/quotation schema/API; payment/expense refinements before R3. Exact type/range choices must precede persistent money fields. | No final monetary representation, rounding, effective quote, pending/profit formula, adjustment or financial-retention behavior implemented. | Product Owner, designated finance owner and Development Lead; actual named joint signatories still pending. |
| Q-08; URS-001–URS-004; URS-030–URS-033; URS-035–URS-039; URS-096–URS-100 | What does each dashboard/report total mean, and which reports belong to the current release? Terms such as revenue, pending, profitability and completed assignments have no complete inclusion/date/currency/freshness definitions. Advanced financial reporting is explicitly future scope. | M09 Reporting; authoritative facts M02–M06 | Early count definitions before R2 dashboards; financial semantics before R3/R4 dependent reports. | No invented revenue/profit/date/status/currency/allocation or reconciliation basis; unavailable facts are not zero. | Product Owner/finance owner and Development Lead; actual named joint signatories still pending. |
| Q-09; URS-044–URS-049; URS-062–URS-066 | When is a selection final, may it be reopened, and who can review or revise editing work? The source requires final selection, limits, editing approval/revisions and history, but does not define states, reopening or concurrent edits. | M05 Workforce editing; M06 selections; M07 deletion interaction | Editing states/review before R3; selection limits/submission/reopening before R4; deletion visibility before R5. Stable subject interfaces affect Q-05 foundation design. | No unapproved states/reopening/limit reset; linking cannot merge or expose another subject's selection/biometric history. | Product Owner and Development Lead; actual named joint signatories still pending. |
| Q-11; URS-053; URS-056–URS-061; ADR-005 requires group photographs, small faces, blur and commercial licensing review. | What face-search quality, speed and cost are acceptable, and how will both candidates be compared fairly? The URS promises authorized matching, not a numeric accuracy threshold. Vendor similarity scores and demos are not comparable evidence. | M07 Face; M06 media, M01 access, provider adapters | Before R5A benchmark/evaluation; approved results before R5B provider decision. Dataset rights/privacy/licensing must precede any real data. | No benchmark run, dataset/threshold commitment, model download, production provider selection or real biometric processing. | Product Owner, Development Lead and designated benchmark/privacy owners; actual named joint signatories still pending. |
| Q-13; URS-035–URS-039; URS-044–URS-061; NFR-012 | Who may upload which files, how large may they be, and how are originals and downloads protected? Photographs, videos, completed editing work and receipts are required, but permitted actors, file formats/sizes and processing limits are unspecified. | M06 Media; M04 receipts, M05 deliverables, M07 selfies | Private-media contract constraints affect R1; receipt/editor formats and limits before R3, gallery delivery before R4, selfies before R5A. | No arbitrary uploads/public originals or adopted candidate size/format limits; do not implement upload acceptance without reviewed rules. | Product Owner, Development Lead and security owner; actual named joint signatories still pending. |
| Q-14; URS-013–URS-014; URS-034; URS-068; URS-072–URS-081 | When should messages be sent, what counts as a duplicate, and what happens after rescheduling or an uncertain delivery? Configurable reminders and duplicate scheduled-notification prevention are required, but timing, retries and provider delivery races are undefined. | M08 Communications; M02 enquiries, M03 events, M04 payments, M06 expiry | R2 admin-enquiry notification subset before delivery; full WhatsApp/scheduling/retry behavior before R3/R4. Early outbox interfaces must remain conditional. | No fire-and-forget acceptance claim, invented reminder timing, exactly-once promise, or retry of uncertain delivery using an assumed policy. | Product Owner, Development Lead and communications owner; actual named joint signatories still pending. |
| Q-15; URS-015–URS-019; URS-068; URS-077–URS-081; NFR-010 | Which language is used when a client's preferred translation is unavailable, and is the whole UI multilingual? English, Gujarati and Hindi messages are explicit, but the phrase agency default or English does not define precedence. It does not require full UI translation. | M02 client preferences; M08 template language; Vue presentation where applicable | Before any R2 admin-enquiry language choice; full template fallback before R3. Basic profile/API locale fields must not settle fallback implicitly. | No automatic adoption of proposed fallback chain or expansion into full UI localization; preserve English/Gujarati/Hindi message requirement. | Product Owner and communications owner; actual named joint signatories still pending. |
| Q-16; URS-082–URS-086 | Who earns a referral reward, when is it earned, and how is it redeemed? The source requires codes, tracking, configurable rewards and redemption history but does not define eligibility, calculation bases, caps or duplicate handling. | M02 CRM referrals; M04 finance facts, M09 reporting | Before R6 referral implementation; reserve attribution interfaces before R2 enquiry input references become fixed. | No reward formula, eligibility, code uniqueness scope, attribution/redemption or accounting behavior invented; remains full product scope. | Product Owner/finance owner and Development Lead; actual named joint signatories still pending. |
| Q-17; URS-087–URS-090 | Which visual settings may an agency customize on its authorized galleries? Studio name/logo, colours, appearance and watermarks are required; arbitrary themes, domains and site building are not current scope. | M01 settings; M06 branding assets/galleries | Before R4 branding; R1 settings/storage contracts must not freeze allowable executable/custom-theme capability. | No arbitrary scripts/themes/domains or unapproved watermark/appearance restrictions. Existing safe input/private storage safeguards remain mandatory. | Product Owner and Development Lead; actual named joint signatories still pending. |

Detailed pending portions of the selected directions are not swept into approval by the deferral count. In particular Q-04 permissions, Q-05 proof/linking, Q-12 retention/consent, Q-18 actual integrations, Q-19 numerical targets, Q-20 recovery/audit values and Q-21 allocations remain conditional. See the [separate target approval table](../architecture/security.md#nfr-target-approval-register) and [Phase 1 entry gate](../development/implementation-roadmap.md#phase-1-entry-gate).

## Approval history

| Version / date | Evidence and scope | Richa | Brijesh / joint owners | Effect |
| --- | --- | --- | --- | --- |
| 1.0 / 2026-11-25 | Richa's Phase 0.4.11 conversation instruction, 11 directions and 10 explicit deferrals | Directions selected; no invented signature | PENDING JOINT APPROVAL; no signature/date recorded | Documentation reconciliation only; no full design, numerical target, provider, implementation or release approval |

For each later decision, record actual approver identity, date, selected scope/parameters, affected original IDs, reason, dependent documents and verification evidence. Version any changed clarification/addendum; retain history and source checksum. If a source requirement changes, use an explicitly approved URS change with ID lineage. If an accepted ADR changes, use its controlled decision process in a separately authorized task. Reconcile traceability/workflows/database/APIs together and obtain affected-owner review; do not retroactively represent the original draft or this version as jointly signed.

## Foundation closure boundary

PHASE 0.4 — OWNER DIRECTIONS RECORDED, ARCHITECTURE RECONCILED, PENDING JOINT APPROVAL.

The original source and all five ADRs remain unchanged. Remaining foundation blockers are joint-owner review, Q-05/ADR-004 clarification, detailed access/identity/privacy/audit/target decisions and explicit implementation authorization; PostgreSQL live verification remains deferred with APPROVED=no. Full acceptance retains all 112 requirements; no production exclusions, benchmark results, hosted CI, backup/restore or business capability verification is claimed.
