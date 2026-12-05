# Pixera proposed api v1 contracts

> Latest owner reconciliation — 2026-11-28: The existing 134 operations and their owners are preserved. Context A remains membership-authorized; full nonmember platform administration needs separately reviewed transport/context and ADR reconciliation, not silent reuse or relabelling of member endpoints. Custom-role, acceptance/recovery and platform-management transport gaps are proposed future contract changes only. Client/guest endpoints are deferred from initial implementation; simulated dispatch grants no identity proof. See the [current approval proposal](../development/foundation-approval.md). Richa's business direction is selected; Brijesh/joint approval and new safeguards are PENDING. Earlier differing proposals below are historical, not accepted rules.

Status: **Conditional reconciled design — Richa's owner directions recorded; PENDING JOINT APPROVAL.** Accepted ADRs remain unchanged; numerical targets, detailed permissions and deferred business rules are not approved.
Authority: [URS addendum v1.0](../requirements/urs-addendum-v1.0.md) and [21-decision status register](../requirements/decision-register.md) distinguish 11 selected directions from 10 deferred decisions. Q-05 is CUSTOM guest plus registered-client access, not browser bearer-token Option C. Registered-client entitlements remain provisional pending Q-05/Q-21 clarification of ADR-004's membership wording.


## Authentication and authorization contexts

| Code | Proposed meaning and boundary |
| --- | --- |
| S | Sanctum-authenticated current user; no agency data merely from login. |
| A | S plus active membership and selected agency from path, owner policy and resource/assignment scope. Never trust a body/header agency ID as proof of membership. |
| P | Explicit platform capability scoped to approved operation, with audit; no generic agency-data bypass. |
| G | Limited, expiring, revocable guest gallery grant tied to stable subject; no account or membership required. |
| R | Sanctum global client login plus explicit active client_resource_grant for the agency/gallery/subject. Login/identity linking alone is insufficient; pending ADR-004 reconciliation. |
| C | Exactly one selected G or R context; never a union of cookies/permissions. Both check publication/gallery lifecycle/mode/subject; active consent applies to biometric processing, not initial consent creation or cleanup. |
| I | Public intake form key resolves an active configured agency and grants creation only; abuse controls; no arbitrary tenant destination. |
| V | Raw-body provider signature verified against the exact server-configured provider account; trusted outbound correlation resolves exactly one tenant-owned attempt/operation and authorized binding before tenant mutation. Unknown/ambiguous correlations reject; replay-safe callback only. |
| B | Purpose-limited registration receipt proof bound to the initiating browser/request; registration-status reads only, no login/resource authority. Exact proof and recovery remain Q-05 pending. |
| E | Purpose-limited public-intake receipt proof bound to the submission; sanitized receipt status only, no enquiry/contact discovery. Q-18 protocol pending. |
| D | Separately verified privacy-request authority bound to the exact agency/gallery/subject/request and cleanup purpose. Can survive resource expiry only under approved Q-12 verification; never gallery, search or general account access. |
| Invite | Invitation and approval-led onboarding selected by Richa Q-03; exact verification/lifecycle pending joint review. Initial public agency self-registration is not authorized. |

AA/PV/ED/client rights follow the **Proposed** [permission matrix](../requirements/business-workflows.md#proposed-actor-and-resource-permission-matrix). Member/grant cookies require CSRF protection on mutations. Recommended same-origin browser setup obtains CSRF cookies through Sanctum's framework `/sanctum/csrf-cookie` route (outside v1), then calls versioned session/use-case endpoints. Gallery cookie/grant flow must also protect cookie-authenticated mutations; a valid link alone does not waive CSRF. No token is stored in localStorage by default.

Raw gallery tokens are returned only at controlled creation/exchange, kept out of URLs/logs where feasible (e.g. fragment-to-body exchange), hashed at rest and excluded from ordinary resources. Any notification retry that needs the raw link uses protected short-lived encrypted secret material/reference. Richa selected CUSTOM Q-05: guests and registered clients, not historical bearer-token Option C. Exact verification/linking/recipient permissions remain provisional. Future bearer/mobile access does not duplicate business Actions or automatically become current mobile-app scope.

### Proposed complete guest bootstrap and subject boundary

Guest gallery access does not require a member login. Proposed Q-05 flow: GET the dedicated v1 gallery CSRF bootstrap to establish a separate anonymous gallery session and return its CSRF token to the same-origin client; POST link exchange with that token; validate the link, rotate only the guest session and return a refreshed CSRF token plus an HttpOnly/Secure/SameSite grant-session cookie scoped to the gallery-access route group. Keep tokens in memory, not localStorage/logs. The main Sanctum authenticated-user session (staff or registered client) is independent and is not replaced by a gallery link exchange. Cookie mutations validate the guest session's token; no blanket API CSRF exemption is proposed. Cookie names/session partitioning are implementation details requiring Q-05 review.

The selected G/R context binds agency, gallery, originating authorization kind/ID and a stable approved gallery_subject_id (recipient/client identity), not only gallery ID. Consents, selfies and searches/results must match that subject and captured grant; another subject or authorization for the same gallery cannot inspect a search or withdraw consent absent an explicitly reviewed continuity rule. Selection allowance belongs to the approved gallery/client-subject scope and survives token/link replacement; a new grant must not reset a maximum. Exact per-client versus per-recipient rules and cross-grant access to previous state remain Q-05/Q-09; default deny any unapproved cross-subject or cross-grant access.

Creating consent requires a valid subject/grant but cannot require already-active consent. Only subsequent selfie upload, search and result use require active consent. Withdrawal/deletion is a cleanup operation, not permission to continue face processing; the verified alternative privacy-request path when access has expired is an unresolved Q-12 item. Authorized system cleanup must still run after access is withdrawn.

For Personalized mode, asset eligibility includes a currently valid result owned by that subject/grant/index generation. Enforce this on listing, direct bytes/variants/downloads and selection items—not merely on the search endpoint. Explicitly authorized Full Gallery mode may expose its published set without a face result, as URS-053 states; provider failure never promotes the mode. Q-09/Q-12 must settle how retained selections are displayed after biometric-result deletion; no relaxed access is silently assumed.

## Endpoint inventory

All paths below are proposed full v1 paths; no routes/controllers are created. “CSRF for writes” means all cookie-authenticated POST/PUT/PATCH/DELETE requests, not GET reads. Each listed method is a separate operation. Every Owner cell names exactly one accountable transport/orchestration module; Collaborators identifies public-contract dependencies only. The owner controls the endpoint policy, Action, transaction boundary, response and planned contract tests; collaborators retain authorization and writes for their own facts. Supporting configuration/correction/onboarding operations are design interpretations, not separately numbered original requirements.

| Design ID | Method | Proposed path | Owner | Collaborators | Auth | Permission/scope | Input/validation contract | Success contract | Source coverage |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| API-001 | POST | `/api/v1/auth/session` | M01 | — | CSRF/public | Login eligibility; bounded failures | email, password; never logged | 200 IdentityResource | NFR-002 |
| API-002 | DELETE | `/api/v1/auth/session` | M01 | — | S + CSRF | Current session | none | 204 | NFR-002 |
| API-003 | GET | `/api/v1/me` | M01 | — | S | Current identity only | none | 200 IdentityResource | NFR-002/003 |
| API-004 | GET | `/api/v1/agencies` | M01 | — | S | Active permitted memberships only | bounded pagination | 200 MembershipResource list | NFR-001/003 |
| API-005 | POST | `/api/v1/platform/agency-invitations` | M01 | — | P | Explicit platform capability; Q-03/Q-04 | invited contact, approved agency context | 201 InvitationResource | §9 agency registration |
| API-006 | POST | `/api/v1/agency-registrations` | M01 | — | Invite + CSRF | Valid approved onboarding invitation; not implicit public signup | invite, agency name, initial identity; Q-03 | 201 AgencyResource / approved activation outcome | §9 agency registration |
| API-007 | GET | `/api/v1/agencies/{agency}` | M01 | — | A | Member of selected agency; filtered settings | none | 200 AgencyResource | NFR-001/003; URS-087–090 |
| API-008 | PATCH | `/api/v1/agencies/{agency}` | M01 | — | A + CSRF | AA agency settings; Q-17 | AgencySettingsInput, expected version | 200 AgencyResource | URS-087–090 |
| API-009 | GET | `/api/v1/agencies/{agency}/memberships` | M01 | — | A | AA membership administration | page/filter allow-list | 200 MembershipResource list | NFR-003 |
| API-010 | POST | `/api/v1/agencies/{agency}/memberships` | M01 | — | A + CSRF | AA approved invitation/role grant | identity reference, approved role(s) | 201 MembershipResource | NFR-003 |
| API-011 | PATCH | `/api/v1/agencies/{agency}/memberships/{membership}` | M01 | — | A + CSRF | AA capability; no self-escalation | approved role/lifecycle change, version, reason | 200 MembershipResource | NFR-003/011 |
| API-012 | GET | `/api/v1/agencies/{agency}/clients` | M02 | — | A | AA | page/search/filter | 200 ClientResource list | URS-015–019 |
| API-013 | POST | `/api/v1/agencies/{agency}/clients` | M02 | — | A + CSRF | AA | ClientInput | 201 ClientResource | URS-015–019 |
| API-014 | GET | `/api/v1/agencies/{agency}/clients/{client}` | M02 | — | A | AA | none | 200 ClientResource | URS-015–019 |
| API-015 | PATCH | `/api/v1/agencies/{agency}/clients/{client}` | M02 | — | A + CSRF | AA | ClientInput, version | 200 ClientResource | URS-015–019 |
| API-016 | GET | `/api/v1/agencies/{agency}/clients/{client}/history` | M02 | — | A | AA | bounded date/type/page filters | 200 ClientHistoryResource | URS-015–019 |
| API-017 | GET | `/api/v1/agencies/{agency}/enquiries` | M02 | — | A + CSRF for writes | AA | page/source/follow-up filters | 200 EnquiryResource list | URS-020–023/005–014 |
| API-018 | POST | `/api/v1/agencies/{agency}/enquiries` | M02 | — | A + CSRF for writes | AA | EnquiryInput | 201 EnquiryResource | URS-020–023/005–014 |
| API-019 | PATCH | `/api/v1/agencies/{agency}/enquiries/{enquiry}` | M02 | — | A + CSRF for writes | AA | EnquiryInput, version | 200 EnquiryResource | URS-020–023/005–014 |
| API-020 | POST | `/api/v1/agencies/{agency}/enquiries/{enquiry}/followups` | M02 | — | A + CSRF for writes | AA | due time/zone, notes | 201 FollowupResource | URS-020–023/005–014 |
| API-021 | POST | `/api/v1/agencies/{agency}/enquiries/{enquiry}/conversions` | M02 | M03 (conversion command) | A + CSRF for writes | AA | client, approved event/status, version; idempotent | 201 EventResource or same prior result | URS-020–023/005–014 |
| API-022 | POST | `/api/v1/public/enquiry-forms/{formKey}/submissions` | M02 | — | I | Active configured form → agency, create only | PublicEnquiryInput; no agency destination field | 202 ReceiptResource + Location API-132; no client list/PII echo | URS-091–095 |
| API-023 | GET | `/api/v1/agencies/{agency}/public-enquiry-forms` | M02 | — | A | AA | bounded page | 200 PublicFormResource list | URS-091 |
| API-024 | POST | `/api/v1/agencies/{agency}/public-enquiry-forms` | M02 | — | A + CSRF | AA | approved form config/origins; Q-18 | 201 PublicFormResource | URS-091 |
| API-025 | GET | `/api/v1/agencies/{agency}/events` | M03 | — | A + CSRF for writes | AA all or PV assigned; ED task context only | page/date/status/assignment filters | 200 EventResource list | URS-005–014 |
| API-026 | POST | `/api/v1/agencies/{agency}/events` | M03 | — | A + CSRF for writes | AA | EventInput | 201 EventResource | URS-005–014 |
| API-027 | GET | `/api/v1/agencies/{agency}/events/{event}` | M03 | — | A + CSRF for writes | AA or assigned authorized staff | none | 200 EventResource | URS-005–014 |
| API-028 | PATCH | `/api/v1/agencies/{agency}/events/{event}` | M03 | — | A + CSRF for writes | AA | EventInput, version; no implicit client reassignment (Q-06/Q-07) | 200 EventResource | URS-005–014 |
| API-029 | DELETE | `/api/v1/agencies/{agency}/events/{event}` | M03 | — | A + CSRF for writes | AA, retention gate Q-07/Q-12 | reason, version | 204 or 409 RETENTION_CONFLICT | URS-005–014 |
| API-030 | POST | `/api/v1/agencies/{agency}/events/{event}/transitions` | M03 | — | A + CSRF for writes | AA; approved transition Q-06 | target source-status, reason, version | 200 EventResource | URS-005–014 |
| API-031 | GET | `/api/v1/agencies/{agency}/calendar` | M03 | — | A + CSRF for writes | AA or PV assigned | from/to/timezone; candidate max 93-day range | 200 CalendarEntryResource list | URS-005–014 |
| API-032 | GET | `/api/v1/agencies/{agency}/event-types` | M03 | — | A + CSRF for writes | AA/member allowed fields | page | 200 EventTypeResource list | URS-005–014 |
| API-033 | POST | `/api/v1/agencies/{agency}/event-types` | M03 | — | A + CSRF for writes | AA if configurable approved Q-06 | type label/config | 201 EventTypeResource | URS-005–014 |
| API-034 | GET | `/api/v1/agencies/{agency}/events/{event}/functions` | M03 | — | A + CSRF for writes | AA or assigned staff | page | 200 FunctionResource list | URS-005–014 |
| API-035 | POST | `/api/v1/agencies/{agency}/events/{event}/functions` | M03 | — | A + CSRF for writes | AA | FunctionInput | 201 FunctionResource | URS-005–014 |
| API-036 | PATCH | `/api/v1/agencies/{agency}/events/{event}/functions/{function}` | M03 | — | A + CSRF for writes | AA | FunctionInput, version | 200 FunctionResource | URS-005–014 |
| API-037 | GET | `/api/v1/agencies/{agency}/events/{event}/assignments` | M03 | — | A + CSRF for writes | AA or permitted assigned view | page | 200 AssignmentResource list | URS-005–014 |
| API-038 | POST | `/api/v1/agencies/{agency}/events/{event}/assignments` | M03 | — | A + CSRF for writes | AA | employee, optional same-event function, role/time | 201 AssignmentResource | URS-005–014 |
| API-039 | DELETE | `/api/v1/agencies/{agency}/events/{event}/assignments/{assignment}` | M03 | — | A + CSRF for writes | AA, audited removal Q-06 | version/reason | 204 | URS-005–014 |
| API-040 | GET | `/api/v1/agencies/{agency}/packages` | M04 | — | A + CSRF for writes | AA finance capability | page/active filter | 200 PackageResource list | URS-024–039 |
| API-041 | POST | `/api/v1/agencies/{agency}/packages` | M04 | — | A + CSRF for writes | AA finance capability | PackageInput | 201 PackageResource | URS-024–039 |
| API-042 | GET | `/api/v1/agencies/{agency}/packages/{package}` | M04 | — | A + CSRF for writes | AA finance capability | none | 200 PackageResource | URS-024–039 |
| API-043 | PATCH | `/api/v1/agencies/{agency}/packages/{package}` | M04 | — | A + CSRF for writes | AA finance capability | PackageInput; new catalog version | 200 PackageResource | URS-024–039 |
| API-044 | GET | `/api/v1/agencies/{agency}/additional-services` | M04 | — | A + CSRF for writes | AA finance capability | page | 200 ServiceResource list | URS-024–039 |
| API-045 | POST | `/api/v1/agencies/{agency}/additional-services` | M04 | — | A + CSRF for writes | AA finance capability | description, exact price/currency; Q-07 | 201 ServiceResource | URS-024–039 |
| API-046 | PATCH | `/api/v1/agencies/{agency}/additional-services/{service}` | M04 | — | A + CSRF for writes | AA finance capability | approved fields/version | 200 ServiceResource | URS-024–039 |
| API-047 | GET | `/api/v1/agencies/{agency}/events/{event}/quotations` | M04 | — | A + CSRF for writes | AA finance capability | page/revision | 200 QuotationResource list | URS-024–039 |
| API-048 | POST | `/api/v1/agencies/{agency}/events/{event}/quotations` | M04 | — | A + CSRF for writes | AA finance capability | QuotationInput; immutable revision snapshot | 201 QuotationResource | URS-024–039 |
| API-049 | GET | `/api/v1/agencies/{agency}/events/{event}/payments` | M04 | — | A + CSRF for writes | AA finance capability | page/date | 200 PaymentResource list | URS-024–039 |
| API-050 | POST | `/api/v1/agencies/{agency}/events/{event}/payments` | M04 | — | A + CSRF for writes | AA finance capability | PaymentInput; idempotency key | 201 PaymentResource | URS-024–039 |
| API-051 | POST | `/api/v1/agencies/{agency}/payments/{payment}/adjustments` | M04 | — | A + CSRF for writes | AA finance capability | approved correction/reason/version; Q-07 | 201 AdjustmentResource | URS-024–039 |
| API-052 | GET | `/api/v1/agencies/{agency}/expenses` | M04 | — | A + CSRF for writes | AA finance capability | page/event/category/date | 200 ExpenseResource list | URS-024–039 |
| API-053 | POST | `/api/v1/agencies/{agency}/expenses` | M04 | — | A + CSRF for writes | AA finance capability | ExpenseInput | 201 ExpenseResource | URS-024–039 |
| API-054 | PATCH | `/api/v1/agencies/{agency}/expenses/{expense}` | M04 | — | A + CSRF for writes | AA finance capability | approved correction/history/version | 200 ExpenseResource | URS-024–039 |
| API-055 | POST | `/api/v1/agencies/{agency}/expenses/{expense}/receipts` | M04 | — | A + CSRF for writes | AA finance capability | completed same-agency asset reference | 201 ReceiptResource | URS-024–039 |
| API-056 | GET | `/api/v1/agencies/{agency}/expense-categories` | M04 | — | A + CSRF for writes | AA finance capability | page | 200 CategoryResource list | URS-024–039 |
| API-057 | POST | `/api/v1/agencies/{agency}/expense-categories` | M04 | — | A + CSRF for writes | AA finance capability | approved category fields | 201 CategoryResource | URS-024–039 |
| API-058 | GET | `/api/v1/agencies/{agency}/employees` | M05 | — | A + CSRF for writes | AA; self/assigned subset if approved | page/type/status | 200 EmployeeResource list | URS-040–049/066 |
| API-059 | POST | `/api/v1/agencies/{agency}/employees` | M05 | — | A + CSRF for writes | AA | EmployeeInput | 201 EmployeeResource | URS-040–049/066 |
| API-060 | GET | `/api/v1/agencies/{agency}/employees/{employee}` | M05 | — | A + CSRF for writes | AA or permitted self subset | none | 200 EmployeeResource | URS-040–049/066 |
| API-061 | PATCH | `/api/v1/agencies/{agency}/employees/{employee}` | M05 | — | A + CSRF for writes | AA | EmployeeInput, version | 200 EmployeeResource | URS-040–049/066 |
| API-062 | GET | `/api/v1/agencies/{agency}/editing-tasks` | M05 | — | A + CSRF for writes | AA or assigned ED | page/status/deadline | 200 EditingTaskResource list | URS-040–049/066 |
| API-063 | POST | `/api/v1/agencies/{agency}/editing-tasks` | M05 | — | A + CSRF for writes | AA | TaskInput | 201 EditingTaskResource | URS-040–049/066 |
| API-064 | GET | `/api/v1/agencies/{agency}/editing-tasks/{task}` | M05 | — | A + CSRF for writes | AA or assigned ED | none | 200 EditingTaskResource | URS-040–049/066 |
| API-065 | PATCH | `/api/v1/agencies/{agency}/editing-tasks/{task}` | M05 | — | A + CSRF for writes | AA or assigned ED field allow-list | approved task fields, version | 200 EditingTaskResource | URS-040–049/066 |
| API-066 | POST | `/api/v1/agencies/{agency}/editing-tasks/{task}/transitions` | M05 | — | A + CSRF for writes | AA or assigned ED by transition Q-09 | target state, version | 200 EditingTaskResource | URS-040–049/066 |
| API-067 | POST | `/api/v1/agencies/{agency}/editing-tasks/{task}/deliverables` | M05 | — | A + CSRF for writes | Assigned ED or AA | completed authorized asset references | 201 DeliverableResource | URS-040–049/066 |
| API-068 | POST | `/api/v1/agencies/{agency}/editing-tasks/{task}/reviews` | M05 | — | A + CSRF for writes | AA | approve/request revision, reason, version | 201 ReviewResource | URS-040–049/066 |
| API-069 | POST | `/api/v1/agencies/{agency}/upload-intents` | M06 | M04/M05/M01 (source-parent policy as applicable) | A + CSRF for writes | AA or specifically authorized uploader | UploadIntentInput; receipt/task/gallery context | 201 UploadIntentResource | URS-038/047/050–055/062–071/087–090 |
| API-070 | POST | `/api/v1/agencies/{agency}/upload-intents/{intent}/completion` | M06 | M04/M05/M01 (source-parent policy as applicable) | A + CSRF for writes | Original authorized uploader or AA | checksum/size/type/object confirmation | 200 AssetResource if complete, otherwise 202 ProcessingResource + Location API-126 | URS-038/047/050–055/062–071/087–090 |
| API-071 | GET | `/api/v1/agencies/{agency}/assets/{asset}/content` | M06 | M04/M05/M01 (source-parent policy as applicable) | A + CSRF for writes | Owner-resource policy, not ID alone | variant/range if supported | 200/206 private bytes | URS-038/047/050–055/062–071/087–090 |
| API-072 | GET | `/api/v1/agencies/{agency}/galleries` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | page/event/function/client filters | 200 GalleryResource list | URS-038/047/050–055/062–071/087–090 |
| API-073 | POST | `/api/v1/agencies/{agency}/galleries` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | GalleryInput | 201 GalleryResource | URS-038/047/050–055/062–071/087–090 |
| API-074 | GET | `/api/v1/agencies/{agency}/galleries/{gallery}` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | none | 200 GalleryResource | URS-038/047/050–055/062–071/087–090 |
| API-075 | PATCH | `/api/v1/agencies/{agency}/galleries/{gallery}` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | expiry/download/watermark/selection policy, version | 200 GalleryResource | URS-038/047/050–055/062–071/087–090 |
| API-076 | POST | `/api/v1/agencies/{agency}/galleries/{gallery}/publications` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | same-gallery completed asset publication changes | 200 PublicationResource | URS-038/047/050–055/062–071/087–090 |
| API-077 | POST | `/api/v1/agencies/{agency}/galleries/{gallery}/grants` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | client/modes/permissions/expiry; Q-05 | 201 GrantResource; raw link only on creation | URS-038/047/050–055/062–071/087–090 |
| API-078 | PATCH | `/api/v1/agencies/{agency}/galleries/{gallery}/grants/{grant}` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | approved expiry/permission changes, version | 200 GrantResource without raw secret | URS-038/047/050–055/062–071/087–090 |
| API-079 | DELETE | `/api/v1/agencies/{agency}/galleries/{gallery}/grants/{grant}` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | reason/version | 204 revoke, not secret/history deletion | URS-038/047/050–055/062–071/087–090 |
| API-080 | GET | `/api/v1/agencies/{agency}/galleries/{gallery}/selections` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA | page/client/submission filter | 200 SelectionResource list | URS-038/047/050–055/062–071/087–090 |
| API-081 | POST | `/api/v1/agencies/{agency}/galleries/{gallery}/selections/{selection}/reopening` | M06 | M02/M03 (client/event context) | A + CSRF for writes | AA only if Q-09 approves | reason/version | 200 SelectionResource or disabled until approval | URS-038/047/050–055/062–071/087–090 |
| API-082 | POST | `/api/v1/agencies/{agency}/galleries/{gallery}/selections/{selection}/editing-tasks` | M05 | M06 (authorized selection snapshot), M03 (event context) | A + CSRF for writes | AA | approved submission snapshot and task details | 201 EditingTaskResource | URS-038/047/050–055/062–071/087–090 |
| API-083 | POST | `/api/v1/gallery-access/exchanges` | M06 | — | Guest link + mandatory guest CSRF | Validate secret without enumeration; Q-05 | opaque link token in body, requested gallery mode | 200 GrantContextResource; proposed HttpOnly grant cookie | URS-052–055/059 |
| API-084 | GET | `/api/v1/gallery-access/galleries/{gallery}` | M06 | — | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | mode validated against grant | 200 ClientGalleryResource | URS-050/053/054/069/090 |
| API-085 | GET | `/api/v1/gallery-access/galleries/{gallery}/assets` | M06 | — | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | page, approved mode/result scope | 200 PublishedAssetResource list | URS-051/053/054/059 |
| API-086 | GET | `/api/v1/gallery-access/galleries/{gallery}/assets/{asset}/content` | M06 | — | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | authorized variant/download | 200/206 protected bytes | URS-054/059/069 |
| API-087 | GET | `/api/v1/gallery-access/galleries/{gallery}/selection` | M06 | — | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | none | 200 SelectionResource | URS-062–064 |
| API-088 | PUT | `/api/v1/gallery-access/galleries/{gallery}/selection` | M06 | — | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | full asset-id set, expected version; idempotent | 200 SelectionResource | URS-062–064 |
| API-089 | POST | `/api/v1/gallery-access/galleries/{gallery}/selection/submissions` | M06 | — | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | expected version, idempotency key | 201 SelectionSubmissionResource | URS-065 |
| API-090 | POST | `/api/v1/gallery-access/galleries/{gallery}/biometric-consents` | M07 | M06 (GalleryAccess/private storage) | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; initial consent creation needs no prior consent | approved text/version/purpose; Q-12 | 201 ConsentResource | URS-060 |
| API-091 | DELETE | `/api/v1/gallery-access/galleries/{gallery}/biometric-consents/{consent}` | M07 | M06 (GalleryAccess/private storage) | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; own withdrawal needs no active consent; post-expiry verified request pending Q-12 | withdraw own consent | 202 DeletionResource + Location API-127; withdrawal effective immediately, erasure tracked | URS-060/061 |
| API-092 | POST | `/api/v1/gallery-access/galleries/{gallery}/selfie-upload-intents` | M07 | M06 (GalleryAccess/private storage) | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | type/size/checksum, active consent | 201 UploadIntentResource | URS-056/060/061 |
| API-093 | POST | `/api/v1/gallery-access/galleries/{gallery}/face-searches` | M07 | M06 (GalleryAccess/private storage) | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | completed selfie intent, consent/version | 202 FaceSearchResource + Location API-094 | URS-053/056–059 |
| API-094 | GET | `/api/v1/gallery-access/galleries/{gallery}/face-searches/{search}` | M07 | M06 (GalleryAccess/private storage) | C + CSRF for cookie writes | Selected G/R authorization, exact gallery/subject, current permission/mode; active consent for face processing | bounded result page | 200 FaceSearchResource / authorized matches only | URS-057–059/061 |
| API-095 | POST | `/api/v1/gallery-access/selfie-upload-intents/{intent}/completion` | M07 | M06 (GalleryAccess/private storage) | C + CSRF | Own G/R authorization, gallery/subject and active consent | checksum/size/type confirmation | 200 TemporarySelfieResource | URS-056/060/061 |
| API-096 | GET | `/api/v1/agencies/{agency}/message-templates` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | page/channel/purpose | 200 TemplateResource list | URS-013/014/034/068/072–081 |
| API-097 | POST | `/api/v1/agencies/{agency}/message-templates` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | approved purpose/channel/template fields | 201 TemplateResource | URS-013/014/034/068/072–081 |
| API-098 | PATCH | `/api/v1/agencies/{agency}/message-templates/{template}` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | approved edits/version | 200 TemplateResource | URS-013/014/034/068/072–081 |
| API-099 | PUT | `/api/v1/agencies/{agency}/message-templates/{template}/translations/{locale}` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | allowed variables/body/version; en/gu/hi | 200 TranslationResource | URS-013/014/034/068/072–081 |
| API-100 | GET | `/api/v1/agencies/{agency}/notification-schedules` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | page/source/purpose/state | 200 ScheduleResource list | URS-013/014/034/068/072–081 |
| API-101 | POST | `/api/v1/agencies/{agency}/notification-schedules` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | source, recipient, offset/instant/zone/purpose | 201 ScheduleResource | URS-013/014/034/068/072–081 |
| API-102 | PATCH | `/api/v1/agencies/{agency}/notification-schedules/{schedule}` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | approved reschedule/state/version | 200 ScheduleResource | URS-013/014/034/068/072–081 |
| API-103 | POST | `/api/v1/agencies/{agency}/notifications` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | source/recipient/template/purpose; idempotent | 202 NotificationResource + Location API-131; not delivery confirmation | URS-013/014/034/068/072–081 |
| API-104 | GET | `/api/v1/agencies/{agency}/communication-history` | M08 | — | A + CSRF for writes | AA communications capability; recipient consent checked | bounded client/event/status/date filters | 200 DeliveryResource list | URS-013/014/034/068/072–081 |
| API-105 | POST | `/api/v1/integrations/whatsapp/events` | M08 | — | V | Exact provider account + raw signature + trusted outbound operation/binding correlation; reject unknown/ambiguous tenant | raw signed provider event; bounded size | 200 recorded or 202 durably accepted event; internal completion linked to API-104/131, replay-safe | URS-075/076 |
| API-106 | GET | `/api/v1/agencies/{agency}/referral-programs` | M02 | M04 (approved financial facts only) | A + CSRF for writes | AA referral capability; decision-gated Q-16 | page/status | 200 ReferralProgramResource list | URS-082–086 |
| API-107 | POST | `/api/v1/agencies/{agency}/referral-programs` | M02 | M04 (approved financial facts only) | A + CSRF for writes | AA referral capability; decision-gated Q-16 | approved eligibility/reward policy; Q-16 | 201 ReferralProgramResource | URS-082–086 |
| API-108 | PATCH | `/api/v1/agencies/{agency}/referral-programs/{program}` | M02 | M04 (approved financial facts only) | A + CSRF for writes | AA referral capability; decision-gated Q-16 | new approved policy version | 200 ReferralProgramResource | URS-082–086 |
| API-109 | GET | `/api/v1/agencies/{agency}/referral-codes` | M02 | M04 (approved financial facts only) | A + CSRF for writes | AA referral capability; decision-gated Q-16 | page/program/source | 200 ReferralCodeResource list | URS-082–086 |
| API-110 | POST | `/api/v1/agencies/{agency}/referral-codes` | M02 | M04 (approved financial facts only) | A + CSRF for writes | AA referral capability; decision-gated Q-16 | approved program/client/source and unique code scope | 201 ReferralCodeResource | URS-082–086 |
| API-111 | GET | `/api/v1/agencies/{agency}/referral-attributions` | M02 | M04 (approved financial facts only) | A + CSRF for writes | AA referral capability; decision-gated Q-16 | page/client/enquiry/event | 200 AttributionResource list | URS-082–086 |
| API-112 | GET | `/api/v1/agencies/{agency}/referral-rewards` | M02 | M04 (approved financial facts only) | A + CSRF for writes | AA referral capability; decision-gated Q-16 | page/status | 200 RewardResource list | URS-082–086 |
| API-113 | POST | `/api/v1/agencies/{agency}/referral-rewards/{reward}/redemptions` | M02 | M04 (approved financial facts only) | A + CSRF for writes | AA referral capability; decision-gated Q-16 | approved redemption rule/reason; idempotent | 201 RedemptionResource | URS-082–086 |
| API-114 | GET | `/api/v1/agencies/{agency}/dashboard` | M09 | — | A | AA agency dashboard | approved date/status filters | 200 DashboardResource + freshness | URS-001–004 |
| API-115 | GET | `/api/v1/agencies/{agency}/reports/{report}` | M09 | — | A | AA permitted report kind; no implicit platform aggregation | allow-listed kind, bounded dates/filter/sort/page | 200 ReportResource + provenance/freshness | URS-039/096–100 |
| API-116 | GET | `/api/v1/gallery-access/csrf-cookie` | M06 | M01 (session identity/CSRF support) | Public guest bootstrap | Same-origin anonymous gallery session only; no member/resource authority | none; bounded bootstrap rate | 200 fresh CSRF token metadata + separate guest-session cookie | URS-052–055; NFR-002/003/008 |
| API-117 | POST | /api/v1/auth/client-registrations | M01 | — | Public + CSRF | Create global client identity only; no agency/membership/resource grant | identity/credential inputs; proof pending Q-05 | 202 safe RegistrationStatusResource + Location API-128 and B proof | Q-05 custom; NFR-002/008 |
| API-118 | POST | /api/v1/client-account-links | M02 | M01 (principal eligibility), M06 (dependent grant lifecycle) | S + CSRF and separately verified scoped proof | Current principal; contact match/guest cookie alone insufficient | opaque single-use principal/tenant/subject proof; pending protocol | 202 LinkRequestResource + Location API-129; no automatic access | Q-05 custom; URS-015–019/052–059 |
| API-119 | POST | /api/v1/client-account-links/{link}/confirmations | M02 | M01 (principal eligibility), M06 (dependent grant lifecycle) | S + CSRF and reviewed confirmation authority | Exact principal/client/subject; proof expiry/replay/transfer checks | reviewed proof/version; no caller-controlled authority | 200 LinkResource or 409; grants stay explicit | Q-05 custom; NFR-001/003/008/011 |
| API-120 | GET | /api/v1/client-access/gallery-grants | M06 | — | S plus own explicit account grants | Only currently authorized own summaries; no CRM/agency member discovery | bounded page; no arbitrary user/agency search | 200 ClientAccessGrantResource list | Q-05 custom; URS-050/052–055/059 |
| API-121 | GET | /api/v1/client-access/gallery-grants/{access} | M06 | — | R | Exact principal/subject and current gallery lifecycle | none | 200 ClientAccessGrantResource | Q-05 custom; URS-052–055/059 |
| API-122 | POST | /api/v1/client-access/gallery-grants/{access}/context | M06 | M01 (session identity/CSRF support) | R + Sanctum session CSRF | Select this permitted account context; never union guest authority | version and permitted mode | 200 GalleryAccessContextResource; no new grant | Q-05 custom; URS-053–055/059 |
| API-123 | POST | /api/v1/agencies/{agency}/galleries/{gallery}/client-access-grants | M06 | — | A + CSRF | Approved AA capability; verified scoped recipient; no global account enumeration | recipient reference, permissions/modes/expiry/version; matrix pending | 201 audited ClientAccessGrantResource | Q-05 custom; URS-052–055/059; NFR-011 |
| API-124 | PATCH | /api/v1/agencies/{agency}/galleries/{gallery}/client-access-grants/{access} | M06 | — | A + CSRF | Exact parent/user/subject; approved revoke/expiry capability | allow-listed change, reason/version; no ambiguous revival | 200 ClientAccessGrantResource; dependent contexts invalidated | Q-05 custom; URS-055/069/070; NFR-011 |
| API-125 | DELETE | /api/v1/client-account-links/{link} | M02 | M01 (principal eligibility), M06 (dependent grant lifecycle) | S + CSRF and approved unlink authority | Own verified link; reviewed dependency revocation; no history transfer | reason/version; unlink/recovery policy pending | 202 LinkRevocationStatusResource + Location API-130 or safe denial | Q-05 custom; NFR-001/008/011 |
| API-126 | GET | `/api/v1/agencies/{agency}/media-processing/{processing}` | M06 | M04/M05/M01 (source-parent policy) | A | Original authorized uploader or approved AA; exact source-parent capability rechecked | none | 200 ProcessingResource; terminal result reference only if still authorized | API-070 completion support; URS-038/047/050–055/062–071/087–090 |
| API-127 | GET | `/api/v1/gallery-access/galleries/{gallery}/biometric-deletions/{deletion}` | M07 | M06 (subject/context verification) | C or D | Exact subject and originating authorization, or approved request-bound D proof; no active consent needed | none | 200 DeletionResource; sanitized cleanup evidence only | API-091/133 support; URS-060/061; Q-12 pending |
| API-128 | GET | `/api/v1/auth/client-registrations/{registration}` | M01 | — | B | Exact initiating registration receipt; non-enumerating, no agency access | none | 200 safe RegistrationStatusResource; no account-existence disclosure | API-117 completion support; Q-05; NFR-002/008 |
| API-129 | GET | `/api/v1/client-account-links/{link}/requests/{request}` | M02 | M01/M06 (eligibility/dependent rights) | S | Own exact link request; proof state redacted, no implicit resource access | none | 200 LinkRequestResource; awaiting confirmation/completed/failed state | API-118/119 completion support; Q-05; URS-015–019/052–059 |
| API-130 | GET | `/api/v1/client-account-links/{link}/revocations/{revocation}` | M02 | M01/M06 (revocation evidence) | S | Own exact revocation receipt; purpose-limited read remains after link revocation; account recovery pending Q-05 | none | 200 LinkRevocationStatusResource; no revived grant or history transfer | API-125 completion support; Q-05; NFR-001/008/011 |
| API-131 | GET | `/api/v1/agencies/{agency}/notifications/{notification}` | M08 | — | A | Current approved communications capability; exact tenant intent/attempts only | none | 200 NotificationResource; accepted/processing/delivery outcome distinguished | API-103/105 support; URS-013/014/034/068/072–081; Q-14/Q-18 |
| API-132 | GET | `/api/v1/public/enquiry-forms/{formKey}/receipts/{receipt}` | M02 | — | E | Exact submission receipt; no contact/enquiry details or arbitrary tenant routing | none | 200 sanitized ReceiptResource; acceptance/completion distinguished | API-022 completion support; URS-091–095; Q-18 |
| API-133 | POST | `/api/v1/privacy-requests` | M07 | M06 (scoped subject evidence) | D + CSRF for cookie proof | Proposed verified post-expiry biometric cleanup request only; Q-12 verification/issuance pending, disabled until approved | opaque request-bound proof, purpose, idempotency key; no caller-chosen tenant authority | 202 PrivacyRequestResource + Location API-134; cleanup status API-127 | API-091 alternative after expiry; URS-060/061; Q-12 pending |
| API-134 | GET | `/api/v1/privacy-requests/{request}` | M07 | M06 (scoped subject evidence) | D | Exact verified request/subject; post-expiry status only, no gallery/search access | none | 200 PrivacyRequestResource; bounded deletion reference/status only | API-133 completion support; URS-060/061; Q-12 pending |

Proposed report-kind allow-list: events, clients, enquiries, employees, revenue, payments, expenses, event-profitability, pending-editing, completed-assignments and gallery-usage. Unknown kinds/filters/sorts are rejected. Supporting tables do not imply a generic CRUD endpoint. No subscription, online payment gateway, mobile app or custom-domain endpoint is added from §8.

## Phase 0.4.11 API delta and client-access conditions

API-001/002 authenticate/log out the single global principal. Login alone grants neither tenant nor resource access. API-083 remains guest-only with mandatory guest CSRF; API-084–095 use C, explicitly G or R. Registered clients select an authorized account context through API-122 with authenticated-user CSRF. Guests use independent guest-session cookies/CSRF. Coexisting sessions never combine permissions. Resolve a fresh immutable context and verify gallery, subject, mode and originating authorization on every operation/idempotent replay. API-116 remains guest bootstrap only.

API-117–125 add nine **Proposed, gated** operations for registration, verified link request/confirmation/unlink, own account-grant discovery/context selection and authorized grant management. Historical Phase 0.4.11 subtotal: 125 proposed operations; the FA-008 supporting delta below brings the current inventory to 134. These are supporting interpretations of Q-05, not new original URS IDs or implemented routes. Exact verification/recovery/linking/permissions and Q-05/Q-21 reconciliation of unchanged ADR-004 block finalization.

Link proofs are purpose/tenant/subject/principal-bound, single-use, expiring and audited. Email/telephone equality, an arbitrary user_id/agency_id or a forwarded link alone cannot establish the required account-recipient proof. Registration/confirmation never issues a grant by implication; issuance is separately authorized and audited. Replays cannot duplicate/broaden rights. Verification, link, registration and discovery limits remain subject to Q-19; account existence must not leak.

Shared C operations reuse the same owner Actions for both clients. Initial consent creation needs no prior consent; withdrawal must not require consent to stay active. Processing/results need active consent, while required system cleanup continues after expiry under Q-12. Linking does not transfer old consent/searches or another subject's selections. Revocation/account suspension/unlink invalidates dependent contexts/caches/jobs according to reviewed dependencies; ambiguous rights deny.

Registered-client resource access without membership differs from literal ADR-004 and remains a conditional proposal pending controlled joint-owner/Development Lead ADR clarification. Original URS §7 rule 8 also requires authorized links: account grants must retain approved sharing/link provenance; exact link proof at issuance versus later persistent access needs Q-05 joint clarification. API-120/123 do not authorize bypassing that original rule. Documentation does not enable a bypass.

## Request validation contracts

Only allow-listed fields are accepted. Authority, agency ownership, calculated totals, provider references and audit identity are server-controlled. Reject unknown privileged fields rather than mass-assigning payloads.

| Contract | Proposed shape and checks |
| --- | --- |
| ClientInput | name; mobile/WhatsApp/email/address; preferred_locale en/gu/hi. Requiredness/at-least-one-contact recommendation needs owner confirmation; normalize formats without inventing uniqueness across agencies. |
| EnquiryInput / PublicEnquiryInput | client/contact, source, event interest, follow-up/zone, referral code when applicable. Public form decides agency; website/referral/manual sources retained. Do not accept caller-owned conversion/event IDs unchecked. |
| EventInput / FunctionInput | same-agency client/event on creation; client association is not implicitly PATCH-reassignable pending Q-06/Q-07 historical-attribution policy; approved type, start/end instants + zone, venue/details; permitted source statuses and expected version. Optional function must match both event and agency. No silent default status/transition approval. |
| PackageInput / QuotationInput | versioned catalog descriptions/services, exact amount/currency; quotation references same-agency event/package/service and snapshots historical facts. Client-supplied total is not authoritative. Formula/version rules Q-07. |
| PaymentInput | amount_minor as a decimal integer string, currency, one approved source method Cash/UPI/Bank Transfer/Card, paid_at, optional approved reference; idempotency header required. No PAN/security-code/provider credential fields. Currency must match approved event/quote context. |
| ExpenseInput | exact amount/currency, category, optional event, incurred_at and completed same-agency receipt references; approved correction/version rules. General expense allocation is not guessed. |
| EmployeeInput / TaskInput | permitted profile/type/membership, event/function/selection reference, assigned eligible staff, task name/description/priority/deadline; policy/assignment/version checks. No arbitrary role elevation. |
| UploadIntentInput / completion | purpose + authorized resource parent, content type/length/checksum; bounded staging key assigned by server. Verify bytes and promote to a client-nonwritable immutable final key or bind the exact verified object version/checksum. No still-valid upload capability may overwrite completed/published/receipted/reviewed bytes. Reject stale lifecycle generations and clean late uploads. |
| GalleryInput / GrantInput | explicit G/R recipient ownership with no contact-based linking; same-agency event and optional same-event function; client context, modes, expiry/download/watermark/selection policy. Server issues opaque token; extend/revoke do not silently undo each other. Q-05/Q-13. |
| SelectionInput | asset IDs, expected selection version; verify gallery/subject ownership, current publication and mode eligibility (owned valid match result for personalized access), count/uniqueness/limit under one transaction. Allowance is subject-scoped across link replacement. Submission is idempotent; reopening stays disabled until Q-09 approves. |
| Face input | selected G/R authorization/subject and same-gallery active consent, completed immutable temporary-selfie handle, current lifecycle/index generation and idempotency. Consent creation itself needs no prior consent. Reject other-subject or other-grant consent/selfie/search/result IDs even within the same gallery. Provider choice/thresholds/retention are not caller overrides. |
| Template/notification/referral/branding | explicit agency capability, template variables/locales, approved scheduling/recipient-consent and reward rules, bounded safe colours/media references; no executable markup or secret values accepted. |

Validation bounds such as field lengths and upload/request size are proposed implementation constraints requiring Q-13/Q-19 review, not added original requirements. Tenant-aware exists/unique checks and nested-parent checks apply to every ID, including optional fields.

## Response/resource contracts

Use explicit Laravel API Resources or equivalent approved representations, not raw model serialization. Business UUIDs and existing global user IDs are strings; instants use ISO-8601 UTC plus explicit zone where booking semantics require it. Monetary integer values are strings plus currency, never binary floating numbers. All examples are synthetic; they choose no product currency/provider.

| Resource family | Required proposed representation |
| --- | --- |
| Identity / Membership / Agency | current identity fields, permitted memberships/capabilities, selected agency and safe branding; no password hashes/tokens/provider credentials. |
| Client / Enquiry / Event / Calendar | approved contact/source/language/status/version/time/assignment fields, scoped nested summaries and explicit relationship IDs. Staff responses omit unapproved financial/contact details. |
| Quotation / Payment / Expense | immutable price/revision references, exact money/currency, effective state and redacted history/receipt handles; server-computed received/pending/profit summaries use approved formulas. |
| Upload / Asset / Gallery / Grant | opaque ID/state, safe metadata, publication/expiry/permission/version and controlled content endpoints; no internal storage keys or raw grant secret except designated creation/exchange. |
| Task / Selection | assignment/deadline/review/version or gallery/set/count/remaining/submission snapshot; no other editor/client or gallery's private state. |
| FaceSearch / Consent / Deletion | processing state, consent version/withdrawal/deletion status, authorized asset IDs and bounded match evidence if approved; no vectors, temporary selfie URL or provider payload. |
| Delivery / Referral / Reports | normalized purpose/language/status/history or approved reward facts, aggregate metric definitions/currency/source freshness; no unscoped cross-agency data. |

Successful single/list responses wrap `data` and `meta.request_id`; lists include pagination metadata/links. Example (field values illustrative, not currency policy):

```json
{
  "data": {"id": "<payment-id>", "amount_minor": "12500", "currency": "<approved-currency>", "method": "Cash"},
  "meta": {"request_id": "<request-id>"}
}
```

Example validation/conflict envelope:

```json
{
  "error": {"code": "VALIDATION_FAILED", "message": "The request is invalid.", "fields": {"client_id": ["Invalid reference."]}},
  "meta": {"request_id": "<request-id>"}
}
```

## Pagination, filtering and backward compatibility

Proposed defaults: page 1, per_page 25, max 100; deterministic approved sort with ID tie-breaker. Allow only documented filters/sorts/date windows; relationship expansion is explicit/whitelisted and eagerly loaded. Business imports/exports are not current requirements or endpoints. If separately approved in future, they may reuse the technical async protocol below only after their own scope, format, access and cost contracts are approved. No client-supplied SQL/order column or generic model-field filtering.

Within v1 prefer additive optional fields, stable codes/resource IDs, documented enum changes and compatibility tests. Breaking fields/auth semantics require a new version or explicitly approved transition; release both clients and backend coherently. Same business Actions serve browser/future consumers.

## HTTP errors and side effects

| Status | Proposed use |
| --- | --- |
| 200 / 201 / 202 / 204 | Read/update success / created resource / accepted async operation with Location / completed no-content mutation. |
| 400 / 401 | Malformed request/missing required context / unauthenticated or invalid grant, without existence leakage. |
| 403 / 404 | Forbidden capability within known permitted context / absent or foreign-tenant/nested resource, respectively. Keep enumeration behavior consistent. |
| 409 / 410 | Version/state/idempotency/retention conflict / known grant/gallery expired, only after a validated grant context; invalid tokens remain generic. |
| 413 / 415 / 422 | Oversized payload / unsupported media type / field/tenant-reference validation failure. |
| 429 | Rate/cost limit with safe Retry-After. |
| 500 / 503 | Sanitized unexpected error / temporary unavailable dependency or deferred processing status; no stack trace, secret or raw provider payload. |

Auth failures and unexpected exceptions return JSON on v1, including unauthenticated requests without an Accept header. Database uniqueness races translate to a defined validation/conflict result; they do not expose SQL/tenant details. Never return partial financial/selection success after rollback.

Task PATCH is field-restricted: proposed ED changes are own permitted work notes only; deliverables and Open→In progress, In progress→In review, Changes requested→In progress use dedicated authorized commands. AA manages approved task metadata/assignment, while In review→Approved/Changes requested is AA review only. No PATCH status/assignee/deadline/role payload bypasses these rules. Assignment to one function grants only that function and approved event context, not sibling-function data (Q-04/Q-06/Q-09).

Membership/role/account changes must preserve the last eligible Agency Admin for an active agency, serialized on agency state and all affected agencies for global-account changes. Archived-agency interpretation remains Q-03/Q-04; no unilateral source §7 rule 2 exception is created.

Require a bounded Idempotency-Key on payment, enquiry conversion, final selection and notification/face-job creation. Scope by agency or grant, actor, operation/resource and normalized request hash. Same key + same authorized payload returns prior result; same key + changed payload conflicts. Reauthorize every replay. Owner-approved retention must keep business deduplication keys long enough for replay/history; expiry is not silently fixed at 24 hours.

## Proposed asynchronous acceptance and completion protocol

FA-008 adds API-126–134 as gated supporting operations, preserving API-001–125 and original source IDs. Current total: **134 proposed operations**, each with one owner. These are documentation proposals, not implemented routes or approved business rules.

A 202 means durable acceptance only: commit the owner operation/status record, request hash, scoped idempotency record and dispatch intent atomically before acknowledging. Return the named Resource with opaque operation ID, state, accepted_at, updated_at, terminal_at when applicable, safe error code, request/correlation ID and a Location resolving to the listed authorized GET. No queue-internal ID, secret or provider payload is public. If persistence/dispatch intent fails, return a sanitized error rather than an orphaned status ID. Poll GET returns 200 for the status resource even when its operation failed; Retry-After may guide bounded polling. Final result references require their own current authorization.

Proposed common execution states: accepted → processing → completed or failed; explicit retry_wait/awaiting_confirmation may precede resumed processing. A scheduled notification remains accepted until due. Retryable/uncertain provider outcomes are identified separately and are never reported as delivery or cleanup completion. Registration completion means identity setup only; link completion means association only; neither issues a resource grant. Link revocation denies dependent access immediately and remains processing until approved dependency invalidation evidence is complete. M07 withdrawal likewise stops new biometric use immediately; deletion completes only after required local/object/provider and late-artifact evidence is satisfied. Q-05/Q-12/Q-14 govern the detailed states, deadlines, recovery and retention; no numerical policy is selected.

All async initiations require a bounded idempotency key scoped to owner operation, verified tenant/subject/principal or purpose-bound receipt, plus canonical request hash. Same authorized request returns the same operation/Location; changed payload conflicts. Reauthorize replays, workers and reads; serialize status/version transitions, make terminal completion monotonic and retain dedupe tombstones for the approved replay window. Client retries never create fresh allowance, links, deletion work or duplicate sends. Worker exhaustion/permanent failures record sanitized failed state and audit; retry/uncertainty handling follows approved owner policy rather than an automatic new send.

| Existing async initiation | Completion/status read | Authorization lifecycle |
| --- | --- | --- |
| API-022 public intake | API-132 | E receipt reveals only sanitized submission state; never grants CRM access, even if the form later closes. |
| API-070 media completion | API-126 | A plus current source-parent/uploader permission; no asset delivery merely from a processing ID. |
| API-091 consent withdrawal | API-127 | Exact C origin while valid; after expiry only separately verified D proof under Q-12. System cleanup continues without client access. |
| API-093 face search | API-094 | Exact C subject/origin plus active consent and current generation; expiry/withdrawal blocks results, while cleanup proceeds. |
| API-103 notifications / API-105 callbacks | API-131; API-104 authorized history | A communications permission for clients of the API; provider receives only acknowledgement. Callback event execution is tracked internally against the correlated intent/attempt, including replay/failure audit. |
| API-117 registration | API-128 | B receipt scoped to registration status; no public account enumeration. |
| API-118 link request / API-119 confirmation | API-129 | S plus exact own request; successful association never substitutes for M06 grants. |
| API-125 unlink | API-130 | S plus own revocation receipt survives link removal for status only; does not survive account suspension without approved recovery. |
| API-133 post-expiry privacy request | API-134; API-127 for its deletion | D proof issuance/recovery/reverification pending Q-12; only the exact request/subject's cleanup status remains readable. |

Status IDs and Location are locators, never authority. Recheck tenant, parent, principal/subject, origin and current capability at each read. B/E/D proof material is protected, expiring/revocable, purpose-bound and excluded from URLs/logs; cookie-based proofs require CSRF for writes. Proof lifetimes/renewal and non-enumerating recovery remain pending. Invalid/unproven status access returns generic 401/404; known permitted state conflicts use 409, polling limits 429, unavailable status service 503. A retained status that expires may return 410 only after valid purpose-bound authorization; retention expiry cannot erase required business deduplication/audit evidence. A worker failure is represented in the status resource, not as a fabricated HTTP success of the underlying business effect.

D is a proposed separate privacy-verification process, not an expired gallery grant or mere knowledge of a consent ID. Until Q-12 approves verification, request issuance and post-expiry status recovery, API-133/134 and D use on API-127 remain disabled; no general gallery/face access exception is created. Q-05 registered-resource access still requires controlled ADR-004 and source §7 authorized-link clarification.

Internal variants, indexing, scheduled delivery and deletion jobs retain owner-scoped operation/evidence records; API-074 may expose only authorized gallery processing summary. Internal jobs do not imply a new public endpoint. This shared protocol may support future separately approved business imports/exports; no import/export operation, artifact download or new business requirement is introduced here.

## Proposed rate and cost profiles

These starting values are Pending Q-11/Q-19, not approved quotas: login 5 failed attempts/minute by identity hash and IP; public enquiry 20 submissions/10 minutes per form/IP; grant exchange 20/minute/IP; normal member reads 120/minute and writes 60/minute per user/agency; upload intents 10/minute per actor/agency; face search 5/minute per grant plus approved agency/hour cost ceiling; expensive reports 10/minute per agency. Tune separate authenticated, public and provider-callback policies; do not trust proxy IP headers without configured trusted proxies. Every profile needs success/429/cross-agency bucket tests and backoff behavior.

No actual API endpoint, middleware, rate limiter, cookie setting or data schema is implemented by this document. Live PostgreSQL, hosted CI, provider availability and production behavior remain unverified.
