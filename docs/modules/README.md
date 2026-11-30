# Pixera proposed business module catalogue

> Latest owner reconciliation — 2026-11-28: M01 owns the proposed custom agency role/permission and protected platform/admin-continuity boundaries. Richa selects full audited platform agency management and member-first implementation; detailed catalogue/combination/schema/sensitive-data rules and the platform ADR amendment remain pending. Both developers implement dependency-safe packages and cross-review; assignments are proposed per package, never permanently implementer/reviewer. See the [current approval proposal](../development/foundation-approval.md). Richa's business direction is selected; Brijesh/joint approval and new safeguards are PENDING. Earlier differing proposals below are historical, not accepted rules.

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](../requirements/urs-addendum-v1.0.md) and [21-decision status register](../requirements/decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


| ID | Proposed owner module | Requirement responsibility | Owned data/facts | Public application interfaces | Dependencies | Workflows / milestone |
| --- | --- | --- | --- | --- | --- | --- |
| M01 | Identity and Organizations | NFR-001–003/008/011; URS-087–090 (agency settings); unnumbered agency registration | users (global staff/client login), agencies, memberships, role assignments, agency branding/settings; audit infrastructure stewardship | MembershipAccess, AgencyProfile, AuthorizePlatformOperation | None for identity/tenant resolution; Media contract for branding assets | WF-01, WF-12, WF-14; R1; branding R4 |
| M02 | CRM | URS-015–023, URS-082–086, URS-091–095 | agency clients, audited client_identity_links, enquiries, follow-ups, website forms, referral programs/codes/attribution/reward history | ClientDirectory, EnquiryConversion, ReferralAttribution | M01; Bookings contract for conversion; Communications for delivery | WF-02, WF-11; R2; referrals R6 |
| M03 | Bookings | URS-005–014 (notification effects via M08) | events, functions, event types, hold/status history, event/function staff assignments; calendar queries | BookingContext, BookingCommands, AssignmentCalendar | M01, CRM ClientDirectory, Workforce StaffEligibility, Finance QuoteSnapshot | WF-03; R2 |
| M04 | Finance | URS-024–039; financial facts for URS-003/018/097–098 | packages/versions/services, quotes/snapshots, payments/history, event and general expenses/receipts | QuotationPricing, EventFinancialSummary, RecordPayment, ExpenseFacts | M01; Bookings BookingContext; Media storage contract for receipts; Communications for reminders | WF-04 R2; WF-05 R3 |
| M05 | Workforce | URS-040–049; URS-010/066 collaboration | employee profiles/availability eligibility, editing tasks, assignment/review/revision history | StaffEligibility, AssignedWork, EditingCommands | M01; Bookings context; Media authorized asset/selection references | WF-06; profiles R2; editing R3/R4 |
| M06 | Media and Galleries | URS-050–055, URS-062–071; branding/watermark rendering for URS-087–090 | asset metadata/storage keys, upload intents/variants, galleries/publication, stable gallery subjects, guest grants and registered client_resource_grants, selection allowance owners/sets/items/limits | GalleryAccess, AuthorizedAssetSource, SelectionSummary, PrivateMediaDelivery | M01; CRM client reference; Bookings event/function reference; Communications expiry notifications | WF-07, WF-09; upload core R3; galleries R4 |
| M07 | Face Recognition | URS-056–061; personalized mode in URS-053 | consent records, temporary selfies, gallery/provider index mappings, search jobs, bounded match results, deletion records | GalleryFaceSearch, ConsentLifecycle, BiometricDeletion; provider ports Detect/Index/Search/Delete | M01; M06 GalleryAccess and AuthorizedAssetSource; isolated provider adapters | WF-08; R5; provider decision gated |
| M08 | Communications | URS-013–014, URS-034, URS-068, URS-072–081 (client preference belongs to CRM) | platform/agency account tenant bindings, channel templates/translations, schedules, notification intents, delivery attempts/status, deduplication keys | ScheduleNotification, DeliverTemplate, CommunicationHistory | M01; CRM recipients/language; event/gallery/finance events from owning modules | WF-10; admin-enquiry core R2; full messaging R3; gallery triggers R4 |
| M09 | Reporting | URS-001–004, URS-096–100; summary views for URS-018/039 | rebuildable, tenant-scoped read models/projections and reporting query contracts; no financial/source-of-truth ownership | AgencyDashboard, OperationalReports, StorageUsageReport | M01; published facts/contracts from CRM, Bookings, Finance, Workforce, Media, Communications | WF-13; incremental R2–R4; acceptance R6 |

The catalogue is logical ownership. The [database proposal](../architecture/database-design.md) identifies physical entities; no table/folder/model is created here. Dashboard/calendar are use-case views, not standalone modules; selections remain part of Media; referrals and website intake stay in CRM; package pricing stays in Finance. This avoids one module per scope heading.

## Boundary rules

- Only the owner mutates its data. A cross-module foreign key protects integrity but is not permission to import another module's internal Eloquent model or query its tables.
- Public methods accept explicit actor and verified agency/grant context plus typed input/output DTOs; no query builders or provider SDK payloads cross the boundary.
- Resolve membership and authorization before owner commands; owners recheck resource scope. Employees and clients are agency-owned records; a global login identity does not make client/business data global.
- Bookings owns an event assignment. Workforce owns the employee profile and editing task. Finance owns prices/payment facts. Reporting owns only derived read models.
- Branding values belong to M01; the referenced logo/watermark asset and delivery rules belong to M06. CRM owns client language/preference; M08 snapshots the resolved language per delivery.
- Face owns biometric lifecycle only; Media remains authority for gallery access. A face result cannot expand an access grant.
- Cache, queue, database connection, audit writer and monitoring are shared technical services, not speculative business modules. Their schemas/credentials cannot become a general cross-module data-access shortcut.
- Contract evolution is additive within v1 where feasible; breaking DTO/event changes need explicit compatibility review and migration/backfill plans. Disabled providers/modules reject dependent commands safely and retain historical financial/media references; deleting a directory is not an uninstall.

Proposed directory placement is described in [modular architecture](../architecture/modular-architecture.md). Phase 0.5 coding standards and implementation remain separate authorized work.

## Proposed API accountability — FA-007

Every [API inventory](../architecture/api-standards.md#endpoint-inventory) row names exactly one M01–M09 owner and lists collaborators separately. That owner holds transport, endpoint policy, orchestration Action, local transaction boundary, status/error representation and planned contract tests. Collaborators authorize and mutate only their own facts through public application interfaces; shared infrastructure never acquires domain authority.

| Operations | Single accountable owner | Collaboration and policy/transaction boundary |
| --- | --- | --- |
| API-017–020 enquiries/follow-ups | M02 | CRM policy and writes; event reads use M03 only where needed. |
| API-021 enquiry conversion | M02 | EnquiryConversion Action owns the short orchestration transaction and conversion/idempotency record; M03 BookingCommands authorizes/creates the event in that transaction through its public contract. Failure rolls back local conversion and booking; no internal ORM access. |
| API-069–081 uploads/galleries/selections | M06 | M04/M05/M01 source-parent capabilities gate receipt/task/branding assets where applicable; M02/M03 supply client/event context. M06 owns media/grant/allowance writes. |
| API-082 selection-to-editing task | M05 | EditingCommands Action owns task policy, transaction and idempotency; M06 supplies authorized immutable selection snapshot via SelectionSummary, M03 event context. The gallery-nested route does not transfer task ownership to Media. |
| API-090–095 consent/selfie/search/deletion | M07 | M06 GalleryAccess/private storage supplies scoped authorization and handles; M07 owns biometric lifecycle transaction, worker and deletion status. |
| API-106–113 referrals | M02 | CRM owns reward/redemption facts and policy under Q-16; M04 supplies approved finance facts only. No implied finance posting or ledger. |
| API-116 guest bootstrap; API-122 account context selection | M06 | M01 supplies session identity/CSRF mechanisms; M06 owns resource-context policy and guest boundary, with no permission union. |
| API-118/119/125 link request/confirmation/unlink | M02 | Client association is CRM-owned. M01 verifies principal eligibility; M06 owns dependent resource-grant invalidation. M02 controls association transaction/status; no grant issuance by implication. |
| API-126–134 supporting completion/privacy operations | M06: 126; M07: 127/133/134; M01: 128; M02: 129/130/132; M08: 131 | Each operation retains its initiating owner's policy/evidence; exact collaborators and authorization are listed per API row. Privacy proof remains Q-12 pending. |

Cross-owner changes use documented in-process commands participating in the initiating Action's transaction when atomic local consistency is required, with stable lock order and no nested independent commits. External side effects follow durable dispatch intents after commit. For unlink, deny dependent rights immediately using the authoritative link/revocation state checked by M06; track cache/job invalidation until complete rather than exposing a window or claiming erasure. Cyclic eager dependencies/callback writes and forwarding-only service layers are not introduced; detailed contracts remain Q-21 review proposals.

Historical client attribution stays with M02 CRM references and each source owner, including M03 event, M04 quote/payment, M06 gallery/selection and M08 interactions. M09 consumes retained source facts rather than reassigning history through a current link. M06 owns the common allowance serialization across G/R grants. Callback correlation remains M08-owned with source-owner collaboration. This mapping does not allocate developers, approve deferred rules or create a tenth module.

## Conditional owner baseline

Richa selected retaining these nine modules, not an approved allocation or final contract map. M01's global identity is shared across agencies; M02 client associations remain tenant-owned and are not permissions. M06 grants explicit guest or registered-client resource authority and retains stable recipient ownership. Registered clients do not become agency members; literal ADR-004 reconciliation is a Q-05/Q-21 foundation blocker. No tenth identity/integration module is added.

Q-18 supports both platform-owned and agency-owned integration arrangements through controlled adapters, explicit tenant bindings and authorized credential use. Source facts remain with their owner; no shared credential or account becomes a cross-tenant data shortcut. See the [deferred decision register](../requirements/decision-register.md#deferred-module-decisions) for each module's implementation fence. Full product acceptance still includes all current requirements, including face search and referrals.

## Phase 0.5 development conventions

Logical ownership above remains conditional Phase 0.4 design. The [module development guide](../development/module-development-guide.md) owns the proposed app/Modules tree, layer/registration/discovery/dependency/lifecycle rules; the [repository guide](../development/repository-pattern-guide.md) owns illustrative persistence/DI examples. Use the [module Ready/Done checklist](../development/definition-of-done.md#module-implementation-checklist) and [collaboration workflow](../development/collaboration-workflow.md) before any separately authorized implementation. No folder, contract, migration or developer allocation is created/approved here.
