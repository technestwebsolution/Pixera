# Pixera proposed journeys, permissions and workflow rules

> Latest owner reconciliation — 2026-11-28: The earlier fixed actor-permission matrix and bounded-support examples are historical proposals wherever inconsistent with Richa's latest Q-04 direction. Custom agency roles use supported capabilities and resource/assignment policies rather than role names alone; detailed future business permission catalogues remain review-gated. Super Admin full audited target-agency management does not require the old temporary-support default; its safeguards/ADR amendment remain pending. Initial auth is member-only; client/grant/link/gallery flows remain full-scope future work. Simulated delivery is not proof, acceptance or activation. See the [current approval proposal](../development/foundation-approval.md). Richa's business direction is selected; Brijesh/joint approval and new safeguards are PENDING. Earlier differing proposals below are historical, not accepted rules.

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](urs-addendum-v1.0.md) and [21-decision status register](decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


## Proposed actor and resource permission matrix

AA = Agency Admin; PV = Photographer/Videographer; ED = Editor; C = explicitly selected guest G grant or registered R client_resource_grant; SA = SaaS Super Admin. All mappings beyond explicit source descriptions require Q-04/Q-05 approval. Default deny; an SA name never bypasses agency policies.

| Capability/resource | AA | PV | ED | C | SA |
| --- | --- | --- | --- | --- | --- |
| Agency settings/memberships | Manage own agency within approved capabilities | No | No | No | Explicit platform scope only; audited |
| Clients/enquiries/packages/financial records | Own agency management | No general access | No general access | No financial/client administration assumed | No implicit access |
| Events/calendar | Own agency management | Assigned event/function read, limited fields | Assigned task context only | Gallery-related context only | No implicit access |
| Staff/editing tasks | Own agency management/review | Assigned event read; other rights pending | Own assigned task update/upload under policy | No | No implicit access |
| Gallery publication/grants/media | Own agency manage | Upload only if explicitly granted | Authorized task uploads only | Published/granted media and allowed downloads only | Explicit support capability only |
| Selfie/search/selection | Approved agency operations where justified; no blanket biometric access | No | No | Own authorized gallery, active consent for face processing; selection limit enforced | No blanket biometric access |
| Referrals/branding/WhatsApp/templates/reports | Own agency management/read | No general reports/templates access | Assigned-work view only | Authorized gallery presentation only | Explicit platform operations only |

Cross-tenant IDs, inactive memberships, unassigned resources and revoked/expired grants deny even when the role column says allowed. Field-level disclosure is reviewed separately; a staff event read does not include client payment history. Public website visitors can only submit an enquiry through an active configured form key; they gain no table/list/read capability.

## WF-01 Identity and agency onboarding

Source: NFR-001/002/003/008/011; unnumbered §3/§7/§9 registration. Owners: M01; R1; Q-03–Q-05.

Proposed journey: approved invite/activation → establish global login identity → create/activate agency and first AA membership atomically → authenticate → choose a permitted active agency. Multiple memberships are supported; role changes and platform support scope are audited. Invitation and approval-led agency onboarding is Richa's Q-03 selection; public agency self-registration is not initially authorized. Exact proof, activation and recovery details remain open. Login rotates session; logout invalidates it; failures are bounded/rate-limited and non-enumerating. Duplicate registration/member requests use unique constraints/idempotency. Missing/unauthorized selection fails closed. Deactivation must stop new business access while approved cleanup/audit operations remain possible under scoped system authority.

Source §7 rule 2 also applies after onboarding. Proposed invariant: an active agency always retains at least one active eligible AA. Demotion/revocation/global account deactivation locks the agency (or every affected agency in stable order), checks the post-change eligible-admin count and rejects unsafe last-admin removal. Inactive/archived agency handling needs Q-03/Q-04 approval rather than an assumed exception. Emergency access denial may not silently grant another user admin rights.

## WF-02 CRM, public enquiries and conversion

Source: URS-015–023/091–095; owners M02/M03/M08; R2; Q-04/Q-06/Q-18.

AA records a client/enquiry, source and follow-up; public form resolves agency from a configured form key, validates/limits payload and produces a tenant-owned enquiry. Never accept a public request's arbitrary agency destination. Notify the agency through an approved intent. A conversion command validates enquiry/client/version and asks Bookings to create the requested confirmed/unconfirmed event under approved rules. Record conversion linkage, source/referral and history atomically where owners share a DB transaction; repeated requests return the same result. Do not delete enquiry history or create duplicate events on retries. Invalid contacts/form keys, cross-tenant client IDs, stale versions and provider failures have explicit validation/conflict/pending-delivery outcomes.

## WF-03 Booking and calendar

Source: URS-005–014; owner M03 with M02/M04/M05/M08; R2/R3; Q-06/Q-07/Q-14.

AA creates an event for a same-agency client, adds functions, dates/times/venue/details, selects pricing via Finance and assigns eligible staff to event/functions. PV sees only assignments. Calendar monthly/weekly/daily/list are views of the same authorized schedule and date-range query, not four records.

The source lists statuses but does not prescribe transitions. The following **Proposed** matrix is for owner review; correction/reopening beyond it requires an approved audited rule.

```mermaid
flowchart LR
  Enquiry["Enquiry"]
  FollowUp["Follow-up"]
  Hold["Hold"]
  Confirmed["Confirmed"]
  Completed["Completed"]
  Cancelled["Cancelled"]
  Enquiry --> FollowUp
  Enquiry --> Hold
  Enquiry --> Confirmed
  FollowUp --> Hold
  FollowUp --> Confirmed
  Hold --> Confirmed
  Hold --> FollowUp
  Enquiry --> Cancelled
  FollowUp --> Cancelled
  Hold --> Cancelled
  Confirmed --> Cancelled
  Confirmed --> Completed
```

Proposed hold expiry returns to Follow-up after an approved duration; this is Q-06, not a source rule. Cancellation versus completion prerequisites, timezone and booking conflicts also need approval. Validate function belongs to the same event/agency, end after start and staff eligibility. Lock/version the affected event/assignment before confirming or rescheduling; competing assignments produce a conflict rather than silent overwrite. Scheduled reminders use event version/occurrence keys. Retention prevents physical deletion of financially referenced events until approved policy; gallery expiry does not cascade-delete originals.

If Q-06 chooses overlap prevention, locking different event rows is insufficient: acquire a common employee/calendar lock through Workforce's public contract in the same transaction, in stable employee order, then check all affected bookings/reschedules; alternatively use an approved appropriate database exclusion constraint. A function assignment exposes that function and minimal approved event context, never sibling-function details implicitly.

Client assignment is a stable tenant CRM attribution, independent of contact edits and global-user linking. Pending Q-06/Q-07, deny implicit reassignment to another same-agency client through event edits, conversion retries or linking. Quotes/payments, galleries/subjects, selection submissions and interaction histories retain their originating client references; history/reports cannot move merely because an event or identity association changes. Freezing versus an explicit audited transfer remains an unresolved decision; no transfer endpoint or business rule is approved. See the [proposed attribution constraints](../architecture/database-design.md#proposed-historical-client-attribution--fa-005).

## WF-04 Packages and quotations

Source: URS-024–029; owner M04; R2; Q-07 DEFERRED — NOT APPROVED.

AA manages package/services and builds an event quotation using the approved pricing rules. Preserve selected package version, included services, item prices, currency, quantities and applied totals as a historical snapshot; editing a current package must not rewrite existing bookings. Proposed package-update versioning and quote revisions are design recommendations, not a source schema. Reject foreign agency/service references, mixed currencies, malformed/overflow amounts and stale catalog versions. Decide total/adjustment/rounding rules before implementation. No online quotation acceptance or payment gateway is inferred; both remain source §8 where applicable.

## WF-05 Payments, expenses and financial history

Source: URS-030–039; owner M04/M08/M09; R3; Q-07/Q-08/Q-12.

AA records advance/subsequent payments, payment method and supporting details; received/pending totals use the approved formula and exact currency arithmetic. Record event-specific or general expenses, category and authorized receipt reference. Preserve payment/history and correction evidence; do not mutate old facts invisibly. Proposed starting formula is received = sum of effective recorded payments; pending = approved quotation total minus received; profitability = approved event income basis minus allocated event expenses. These are **Proposed Q-07/Q-08 choices**: treatment of adjustments, overpayments, cancelled events and general-expense allocation is not settled.

A payment-record command validates ownership, positive amount, currency agreement, current event/quote version and request idempotency; use a short transaction/lock so duplicates or concurrent corrections do not corrupt totals. Recording Card/UPI/etc. is not a card-data-storage or gateway requirement. Reject ambiguous duplicate keys with changed payload, negative/overflow values or foreign receipts; rollback all local writes on failure. Reminder delivery failure does not roll back a recorded payment.

## WF-06 Workforce and editing

Source: URS-040–049/066; owners M05/M03/M06; R2–R4; Q-04/Q-09/Q-13.

AA manages employee profiles/types and authorized memberships. Bookings owns event/function assignments after StaffEligibility checks; Workforce owns assigned editing tasks. Editors see deadlines/priority and allowed source assets, upload completed photographs through Media, then request review. AA approves or requests revision; history is retained.

```mermaid
flowchart LR
  Open["Open"]
  Working["In progress"]
  Review["In review"]
  Revision["Changes requested"]
  Approved["Approved"]
  Open --> Working
  Working --> Review
  Review --> Revision
  Revision --> Working
  Review --> Approved
```

These task states/transitions are **Proposed Q-09**, not source-defined names. Validate actor assignment, task/event/selection references and upload completion before review. Concurrent submissions/reviews use expected version; revoked staff access denies new work. A failed upload/scan cannot mark a task approved. No photographer/videographer financial or broad upload privileges are assumed.

Proposed ED transitions are Open→In progress, In progress→In review and Changes requested→In progress. Only AA reviews In review→Approved/Changes requested. ED cannot change assignee, event, priority, deadline or approval state through generic PATCH; own work notes are the proposed editable subset. A selection submission used to create a task must match the task's event/function context, not merely its agency.

## WF-07 Private media, galleries and grants

Source: URS-050–055/067–071/089/090, NFR-008/012; owner M06/M01/M08; R4; Q-05/Q-12/Q-13/Q-17.

AA creates a gallery for a same-agency client event/function; authorized uploaders request bounded private upload intents, upload objects, and complete only verified type/size/checksum/ownership. Publication is explicit. AA sets download/watermark settings and issues/revokes/extends secure sharing access. Clients exchange a valid link for a constrained grant, then see only allowed published media/branding.

Gallery expiry and grant revocation are checked at every read/mutation/delivery; extending expiry does not silently undo explicit revocation (Proposed Q-05). Prefer controlled download delivery for strict revocation. Previously issued object URLs have their own TTL and cannot be described as instantly invalidated by a DB flag; any short-URL alternative needs owner approval. Denied access never falls back to public bucket/object paths.

Object-store timeout leaves a pending/failed upload, not a published asset. Quarantine/reject invalid files without revealing private keys/paths. Cleanup removes only approved unreferenced temporary objects; expiry must not automatically delete original photos. Expiry notification jobs use explicit agency/context and idempotent occurrences; provider outages retain failed/pending status for retry.

Completion binds immutable verified bytes: use an isolated staging upload, then a client-nonwritable final object key or exact version/checksum. Outstanding write capabilities cannot modify a reviewed receipt/deliverable/photo. A gallery grant has an approved stable client/recipient subject; replacing a token does not create a fresh album allowance or expose another subject's private selection/search state. API guest bootstrap/rotation/CSRF is defined separately from member login.

## WF-08 Consented personalized face search

Source: URS-053/056–061; owner M07/M06; R5; Q-10–Q-13.

1. Validate current gallery grant and requested mode.
2. Obtain approved active consent and a validated temporary selfie upload.
3. Enqueue bounded gallery/agency/index-generation-scoped processing through the neutral provider port.
4. Resolve candidates to authorized currently published assets and recheck grant/consent before result access.
5. Expire/delete temporary selfies/biometrics under the approved policy, including provider mappings/deletion evidence.

Cross-agency mappings, withdrawn consent, revoked/expired grants, stale indexes and invalid/provider responses fail closed. No-face/no-match/uncertain scores are not authentication outcomes and do not broaden access. Retried jobs cannot create duplicate searches/cost loops. Approved system-scoped privacy-cleanup jobs must still delete required biometric data after initiating user access is withdrawn; cleanup authority is purpose-bound, not a general user bypass.

Richa's Q-10 interpretation (Python candidate/optional boundary) is recorded in addendum v1.0 pending joint approval. Production provider and real-data processing remain blocked by Q-11 methodology, Q-12 privacy/licensing and benchmark evidence/selection approvals. The benchmark has not been run. Full Gallery remains a separate authorized mode, not an automatic failure fallback.

Deletion fencing is required in the proposal: withdrawal/expiry increments a lifecycle generation and marks deletion pending; uploads/jobs capture the prior generation. Late completion cannot publish results or resurrect objects/indexes. Record in-flight provider attempts/object versions, reject stale completion and clean late artifacts; declare deletion complete only when the approved cleanup evidence and outstanding-capability/attempt conditions are satisfied (Q-12). Grant expiry and consent withdrawal deny new access immediately; actual remote erasure remains a tracked, retryable operation.

Consents/selfies/searches/results are subject- and grant-owned even within a single gallery. Personalized result IDs cannot authorize other published photos through direct-content or selection endpoints. A separate verified privacy request after grant expiry needs Q-12 approval; required system cleanup does not depend on keeping a client grant active.

## WF-09 Album selections

Source: URS-062–066; owner M06/M05; R4; Q-09.

Guest or registered client with a selected authorized G/R context selects only published, authorized gallery assets and sees selected/remaining counts against the configured maximum. Proposed states: draft → submitted; reopening is an explicit admin action only if Q-09 approves it. After final submission, lock changes by default; owner reviews and requests an editing task using the selection snapshot. These lock/reopen rules are proposals, not source additions.

First atomically create/resolve the allowance owner unique by (agency_id,gallery_id,stable subject_id), handling a uniqueness race by loading the same row. Lock that shared owner before set creation or mutation; every G/R grant, replacement link and selection set resolves it. Then lock/version affected sets, authorize items and count/check/write aggregate consumption within the same transaction. A set lock or unique set/item key alone cannot prevent independent first-use allowances. Sets reference the exact scoped owner by FK; no new set or link resets the approved common allowance. Quota values, permitted set cardinality and aggregate counting rule remain Q-05/Q-09/Q-21 pending. Cross-gallery/agency items, stale versions, revoked grants or limit violations reject without partial selection. Expiry/submission/reopening interactions remain decision-gated; do not silently waive expiry.

Use the approved gallery/client-subject key for the set/allowance, not each replaceable grant. A valid grant for another subject in the same gallery cannot inspect or mutate this set. Mode-specific eligibility applies to items and thumbnails/bytes: personalized-only access requires the current subject/grant's authorized match set; Full Gallery requires its separately permitted mode. Whether existing selection visibility survives biometric-result deletion is Q-09/Q-12, not an implicit access expansion.

## WF-10 Notifications and language

Source: URS-013/014/019/034/068/072–081; owner M08 with source modules; R3/R4; Q-14/Q-15/Q-18.

Resolve recipient consent and client language from CRM. Proposed fallback: client preference → available agency default → English; owners must confirm precedence. Snapshot approved template/version/language per occurrence. Event/gallery/finance owner facts create scheduled or manual notification intents; enforce agency/recipient/purpose/source-version/occurrence uniqueness before dispatch. Official WhatsApp integration and delivery history “where available” remain explicit source qualifiers.

Rescheduling cancels/supersedes pending occurrences under Q-14; define race behavior for already-dispatched requests. Bounded transient retries retain provider correlation; unknown timeout is not proof of nondelivery. Verify the raw signed payload under the exact server-configured provider account, then resolve one trusted original tenant-owned outbound attempt/operation and matching authorized binding before tenant mutation. A shared platform account alone cannot select an agency; reject unknown/ambiguous correlation or mismatches, deduplicate by provider/account/event and audit replay. Queued callbacks reload the same account/binding/attempt/lifecycle and apply reviewed out-of-order transitions; see the [callback protocol](../integrations/README.md#proposed-callback-correlation-protocol--fa-002). Do not promise provider exactly-once delivery or infer unrequested email/SMS fallback.

## WF-11 Referrals

Source: URS-082–086; owner M02/M04; R6; Q-16.

AA configures program/code/reward types; capture referral attribution on enquiry/booking and retain reward/redemption history. Uniqueness scope, fixed/discount/percentage basis, eligibility, caps and redemption approval are not settled; proposed API/schema remain blocked until Q-16. Concurrent attribution/redemption requires unique keys and a transaction; duplicate requests return the existing result, not duplicate rewards. Never retroactively change historical rewards because a program changed.

## WF-12 Agency branding

Source: URS-087–090; owner M01/M06; R4; Q-17.

AA updates agency name/logo/allowed colour settings; M06 validates referenced agency-owned assets and renders watermark policy only on authorized client galleries. Validate text/colour/media inputs; do not permit arbitrary scripts/CSS or publicize private originals. Custom domains and advanced website builder remain future source §8 capabilities.

## WF-13 Dashboard and reports

Source: URS-001–004/018/039/096–100; owner M09 and source owners; R2–R4/R6; Q-08/Q-19.

AA requests bounded, agency-scoped metrics/history/report filters. Projection facts include source IDs/version/currency/time; aggregates reconcile to owner truth and exclude invalid/voided states according to approved rules. PV/ED receive only assigned-work views, not general financial/client reports. Enforce allowed filter/sort fields, time windows, pagination and cost limits; current reporting is read-only within approved report contracts. Business imports/exports require separately approved future scope and endpoints before any enqueue/download behavior is designed or implemented. Stale/incomplete projections expose freshness/unavailable status rather than fabricated zero totals. No cross-agency report aggregation is authorized implicitly for SA.

## WF-14 Operational security, backup and acceptance

Source: NFR-001–012; §7/§9; all module owners; R1/R6; Q-19/Q-20.

Run the approved authentication/isolation/authorization/load/browser/private-storage/backup/audit test matrix and record evidence against original IDs. Restore only to an independently approved isolated environment; do not run destructive checks on development/production. Define failure/degradation alerts and escalation owners. Existing SQLite and PostgreSQL guard tests remain technical evidence only; live PostgreSQL approval stays no and hosted CI is not claimed executed.

[Security targets](../architecture/security.md), [database constraints](../architecture/database-design.md), [API contracts](../architecture/api-standards.md) and the [roadmap](../development/implementation-roadmap.md) are linked review drafts. No workflow transition or privilege becomes approved merely because it appears in a diagram.

## Phase 0.4.11 client journeys and access matrix

Richa selected CUSTOM Q-05: support guests without mandatory registration and persistent registered-client access with one global identity. Existing states, timing, verification and permissions remain provisional. Agency member, registered client and guest are separate authorization contexts. A person may have more than one context, but rights never combine implicitly.

| Context | Entry proof / authority | Authorized scope | Explicit denial |
| --- | --- | --- | --- |
| Agency member | Global login plus active agency membership and approved capability/assignment | Selected agency and permitted staff/admin resources | No unrestricted admin/support bypass; preserve last eligible admin; client rights do not follow merely from a staff login. |
| Registered client R | Global login plus explicit active client_resource_grant to a stable gallery subject | Listed own authorized galleries, allowed content/download/selection/face operations only | No agency membership/CRM list/other client's state from registration or email/phone match. ADR-004 clarification is a prerequisite. |
| Guest G | Reviewed limited/expiring/revocable gallery proof and independent guest CSRF/session | Exact granted gallery/subject/modes/permissions | No global account, agency data, broad discovery or automatic subject transfer. Exact proof remains pending. |
| Scoped system cleanup | Purpose-limited recorded deletion/retention authority | Required cleanup/evidence only | No user-visible access expansion; cleanup does not require keeping revoked consent/grants active. |

### Proposed guest and registered gallery access

```mermaid
flowchart LR
  Guest["Guest with scoped link"]
  GuestProof["Reviewed guest proof and CSRF exchange"]
  Account["Registered client global login"]
  AccountGrant["Explicit active tenant gallery subject grant"]
  Context["Select one G or R access context"]
  Policy["Check current gallery subject mode permissions and lifecycle"]
  Content["Permitted gallery bytes selections or consented search"]
  Guest --> GuestProof
  GuestProof --> Context
  Account --> AccountGrant
  AccountGrant --> Context
  Context --> Policy
  Policy --> Content
```

WF-07 entry now accepts exactly G or R after server verification. Registered login can persist across agency engagements, while own-resource discovery returns only explicit valid grants; every gallery request selects the matching tenant scope. Neither registration nor a linked agency CRM record grants resource access. Both paths enforce expiry/revocation/publication, watermark/download limits, subject-owned selections and mode eligibility on listings and direct bytes. Face matching never creates identity or authority. Full Gallery remains independently authorized under URS-053.

### Proposed guest-to-account association

```mermaid
flowchart LR
  GuestSubject["Existing stable guest subject and history"]
  Login["Verified global client login"]
  Proof["Reviewed principal tenant subject linking proof"]
  Link["Audited explicit identity association"]
  Issue["Separately authorized resource grant"]
  Registered["Registered resource access with same approved subject"]
  GuestSubject --> Proof
  Login --> Proof
  Proof --> Link
  Link --> Issue
  Issue --> Registered
```

These arrows show gated steps, not automatic approval: verify account and recipient authority using the still-pending Q-05 protocol, bind proof to principal/tenant/subject, check expiry/single use/version and confirm under reviewed authority. Audit request, proof outcome, confirmation, grant issuance, expiry/revocation, unlink and denied attempts with no raw tokens/PII proofs. Matching email/telephone, possessing an unrelated gallery cookie or merely registering does not suffice.

Preserve stable ownership and selection allowance after linking or login. Do not merge another recipient's history, reset limits, transfer face consent/searches, or revive revoked links/grants. Reject replay, stale/foreign proof, account takeover, ambiguous recipients, expired resource access and concurrent reassignment. Failed association rolls back local facts; no partial entitlement. Unlink/account suspension and grant revocation block dependent access/caches/jobs under reviewed dependency rules; retaining audit/financial/selection evidence is not a transfer of access.

Q-05/Q-21 joint-owner/Development Lead reconciliation of literal ADR-004 is an entry gate for registered-client authorization. Q-04 permissions, Q-09 selection lifecycle and Q-12 consent/retention/recovery exceptions remain gated. Account login and gallery expiry are distinct: persistent authentication never overrides resource expiry; required privacy cleanup can continue after access ends.

## Proposed acceptance/completion journeys — FA-008

The [API async protocol](../architecture/api-standards.md#proposed-asynchronous-acceptance-and-completion-protocol) distinguishes durable 202 acceptance from completed processing. WF-02 intake uses receipt API-132; WF-07 upload processing uses API-126; WF-08 search uses API-094 and withdrawal cleanup uses API-127; WF-10 sends use API-131/history API-104; registration uses API-128, linking API-129 and unlink API-130. Every Location/status read is owner-authorized, replay-safe, bounded and sanitized; an opaque ID is never authority. Polling a failed operation returns its safe failed state, not success of the intended business effect.

The proposed post-expiry privacy journey is request-bound verification → API-133 cleanup acceptance → API-134 request status/API-127 deletion evidence. D privacy authority proves the exact agency/gallery/subject/request through a separately reviewed Q-12 process; an expired link or a known consent ID is insufficient. It permits cleanup/status only, never gallery bytes, searches or selections. Verification, proof issuance/recovery/retention and status lifetime remain Q-12 pending; these operations stay disabled until approval. Required system cleanup still runs after expiry/withdrawal. Local denial is immediate while remote erasure remains processing until provider/object/late-artifact evidence is complete.

Unlink/withdrawal never moves historical CRM, financial, gallery, selection or interaction ownership. Reauthorization on status reads/retries may deny former resource access; own unlink status is narrowly retained after link removal, and biometric cleanup status after expiry needs the separate approved privacy authority. Import/export flows are not added; only the shared technical protocol may be reused if future scope is separately approved.
