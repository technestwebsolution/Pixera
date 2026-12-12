# Pixera Phase 0.4.1 — Original URS study

- Analysis date: 2026-11-25
- Analysis status: Complete for Phase 0.4.1; clarification and source approval remain open.
- Project / repository / branch: Pixera / technestwebsolution/Pixera / richa
- Scope: documentation-only study of the supplied original; no module boundaries, database schemas, API contracts, implementation priorities or acceptance thresholds are finalized.

## 1. Source identity, provenance and authority

**S1** is the [original user-supplied URS attachment](<C:/Users/Admin/.codex/attachments/9e044b43-cddf-4c28-9a42-b46fd10d1b7f/Pasted text.txt>). The user identified this attachment as the URS during the security-audit conversation and explicitly authorized its use for this study.

| Attribute | Exact source evidence / observation |
| --- | --- |
| Document heading | USER REQUIREMENTS SPECIFICATION (URS); Photography Studio Management SaaS |
| Document title field | User Requirements Specification |
| Version | 1.0 |
| Status | Draft |
| Product name in the source | TBD; the separately approved project name is Pixera. The source has not been renamed or edited. |
| Document date | **Not stated.** The approval table has a Date column, but every entry is blank. Filesystem timestamps and this analysis date are not a document issue date. |
| Approval | No recorded names, signatures or dates for Product Owner, Project Manager, Development Lead or Client / Approver. Uploading the draft and authorizing study do not establish signed URS approval. |
| Source format and size | Markdown-formatted plain-text attachment, 17,144 bytes, 416 lines |
| Source location | `C:\Users\Admin\.codex\attachments\9e044b43-cddf-4c28-9a42-b46fd10d1b7f\Pasted text.txt` |
| SHA-256 | `DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B` |
| Repository placeholder | [URS.md](URS.md) is an existing zero-byte placeholder, **not the original specification**. It remains untouched. |
| Traceability placeholder | [requirement-traceability.md](requirement-traceability.md) is empty and is not populated or represented as completed by this study. |

All **S1 §section, Lline** references below refer to the original attachment with line 1 as its first heading, not to this analysis. The attachment is the business-requirements source; the verbatim inventory below is a study aid, not a revised URS. The attachment path is local to the supplying workstation and is not portable to other checkouts. A controlled canonical repository copy and its approval history need a separate explicit instruction; this task does not populate the empty URS file.

Historical agent/workflow statements that the URS was unavailable predate its supply. The current user instruction explicitly resumes Phase 0.4.1. Neither those instruction files nor the original source nor accepted ADRs are changed here.

## 2. Reading method and evidence labels

- **Explicit:** text directly stated by S1. The numbered-requirement inventory and unnumbered rule/acceptance inventories retain original wording and numbering.
- **Interpretation:** an analytical connection between explicit statements; it is labeled and does not create a new requirement or enforce a sequence absent from S1.
- **Unspecified / Open Question:** information missing, ambiguous or potentially inconsistent. No default or resolution is silently adopted.
- **Accepted architecture:** a constraint already approved in the ADRs, distinguished from what S1 itself states. Additional approved technical detail is not relabeled as a URS requirement.

The entire source was read: metadata, sections 1–10, every table, all 100 functional requirements, all 12 NFRs, both bullets of URS-053, the business rules, future list, acceptance conditions and blank approval table. No appendix, separate notes section, revision history, priority scheme, numbered use cases or detailed acceptance-test catalogue is present. Qualifiers such as “subject to business record-retention rules,” “where available” and “may be considered” remain significant.

## 3. Document structure and counts

| Source part | Content / count | Source reference |
| --- | --- | --- |
| Unnumbered introduction | Metadata table; source identity and technology names | S1 L1–15 |
| §1 Purpose | Agency operations and multi-agency separation | S1 L19–25 |
| §2 Scope | 20 named business capabilities | S1 L27–50 |
| §3 User Roles | 6 user roles plus agency-admin authority statement | S1 L52–65 |
| §4 Functional Requirements | 19 groups; **100** IDs, URS-001 through URS-100 | S1 L67–308 |
| §5 Non-Functional Requirements | **12** IDs, NFR-001 through NFR-012 | S1 L312–336 |
| §6 External Interface Requirements | 5 integration rows | S1 L340–350 |
| §7 General Business Rules | 14 original numbered rules, without requirement IDs | S1 L354–369 |
| §8 Future Enhancements | 10 items that may be considered later | S1 L373–386 |
| §9 User Acceptance | 10 original numbered conditions, without requirement IDs | S1 L390–403 |
| §10 Approval | 4 approval roles; all approval fields empty | S1 L407–414 |
| End marker | End of Document; no appendices follow | S1 L416 |

The **112 identified requirement IDs** do not account for every normative statement: metadata, roles, interfaces, rules and acceptance conditions also constrain the product. In particular, agency registration is explicit in §9 condition 1 even though no separate URS-xxx requirement describes its workflow. No new IDs are assigned to unnumbered source material.

Calendar Management is a separate §2 scope entry but sits under Event Management in URS-006. Therefore 20 scope entries and 19 functional groups are consistent counts, not an omitted 101st functional requirement.

## 4. Purpose, objectives and scope

**Explicit summary (S1 §1–2):** the cloud-based SaaS helps photography/videography agencies manage bookings, clients, employees, payments, expenses, galleries, editing, WhatsApp communication and website enquiries, while keeping each agency's accounts and data separate. The source does not provide quantitative business KPIs, a revenue target, a launch date, an initial capacity target or a prioritized release backlog.

The 20 explicit scope entries are Dashboard Management, Event Management, Calendar Management, Client Management, Enquiry Management, Package Management, Payment Management, Expense Management, Employee Management, Task and Editing Management, Photo Gallery Management, Face Recognition, Album Selection, Gallery Expiry Management, WhatsApp Automation, Multi-language Messages, Referral Management, Custom Branding, Website Enquiry Integration, and Reports and Analytics (S1 §2).

These labels describe **business capabilities, not approved module boundaries**.

| Functional group | Preserved ID range | Count |
| --- | --- | --- |
| 4.1 Dashboard Management | URS-001–URS-004 | 4 |
| 4.2 Event Management | URS-005–URS-014 | 10 |
| 4.3 Client Management | URS-015–URS-019 | 5 |
| 4.4 Enquiry Management | URS-020–URS-023 | 4 |
| 4.5 Package Management | URS-024–URS-029 | 6 |
| 4.6 Payment Management | URS-030–URS-034 | 5 |
| 4.7 Expense Management | URS-035–URS-039 | 5 |
| 4.8 Employee Management | URS-040–URS-043 | 4 |
| 4.9 Task and Editing Management | URS-044–URS-049 | 6 |
| 4.10 Photo Gallery Management | URS-050–URS-055 | 6 |
| 4.11 Face Recognition | URS-056–URS-061 | 6 |
| 4.12 Album Selection | URS-062–URS-066 | 5 |
| 4.13 Gallery Expiry Management | URS-067–URS-071 | 5 |
| 4.14 WhatsApp Automation | URS-072–URS-076 | 5 |
| 4.15 Multi-language Messages | URS-077–URS-081 | 5 |
| 4.16 Referral Management | URS-082–URS-086 | 5 |
| 4.17 Custom Branding | URS-087–URS-090 | 4 |
| 4.18 Website Enquiry Integration | URS-091–URS-095 | 5 |
| 4.19 Reports and Analytics | URS-096–URS-100 | 5 |
| Total | URS-001–URS-100 | 100 |

### Future scope and limits

S1 has no dedicated formal “out of scope” section. Its §8 lists these possible future enhancements verbatim:

- Custom agency domains.
- Subscription plan management.
- Online quotation acceptance.
- Digital contracts and signatures.
- Online payment gateway.
- Advanced financial reporting.
- Automated photo categorization.
- AI-assisted photo selection.
- Mobile application.
- Advanced website builder.

These are not mandatory initial-release commitments and are not permanent technical prohibitions. Promoting one into current scope requires clarification/approval. Current basic financial reporting must not be erased because “Advanced financial reporting” is future; current recording of Cash/UPI/Bank Transfer/Card payments does not by itself require the future online payment gateway. Mobile web compatibility is current (NFR-010); a mobile application is future. Multi-language requirements concern message templates/preferences; full UI localization is not explicitly specified. Custom branding is current; custom agency domains are future. No unmentioned capability is declared required or prohibited by this analysis.

## 5. Users, stakeholders and permissions

| Explicit user role | Original description | Source reference |
| --- | --- | --- |
| SaaS Super Admin | Manages the overall SaaS platform and agencies | S1 §3, L58 |
| Agency Admin | Manages the photography agency | S1 §3, L59 |
| Photographer | Views assigned photography events | S1 §3, L60 |
| Videographer | Views assigned videography events | S1 §3, L61 |
| Editor | Manages assigned editing tasks | S1 §3, L62 |
| Client | Accesses shared photo galleries and selects photographs | S1 §3, L63 |

The Agency Admin controls agency-level data and user permissions (S1 L65). The approval stakeholders explicitly named by role are Product Owner, Project Manager, Development Lead and Client / Approver (§10); no individuals or delegation rules are supplied. Photography/videography agencies are the explicit primary customer group.

**Unspecified:** “admin” in individual requirements is not consistently qualified as Agency Admin or SaaS Super Admin; role descriptions are not a complete permissions matrix. SaaS Super Admin cross-agency support access, registration ownership, role assignment and user/account lifecycle are not detailed. Photographer/videographer role descriptions only mention viewing assignments; they do not automatically grant upload, financial or administration access. Client account/login requirements versus authorized-link access are not resolved. See Q-03–Q-05.

## 6. Functional requirement inventory — original wording

IDs and body text are copied from S1, not paraphrased. Table line breaks render original paragraphs/bullets using `<br>`; URS-053 includes both gallery modes.

### 4.1 Dashboard Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-001 | S1 §4.1, L71 | The system shall provide a dashboard displaying important business information. |
| URS-002 | S1 §4.1, L73 | The dashboard shall display total clients, enquiries, confirmed events, upcoming events and completed events. |
| URS-003 | S1 §4.1, L75 | The dashboard shall display total revenue, pending payments and expenses. |
| URS-004 | S1 §4.1, L77 | The dashboard shall display pending editing tasks and upcoming employee assignments. |

### 4.2 Event Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-005 | S1 §4.2, L81 | The system shall allow the admin to create, view, edit and delete events, subject to business record-retention rules. |
| URS-006 | S1 §4.2, L83 | The system shall provide an event calendar with monthly, weekly, daily and list views. |
| URS-007 | S1 §4.2, L85 | The system shall allow the admin to select event types such as Wedding, Engagement, Maternity, Baby Shower, Birthday and Pre-wedding. |
| URS-008 | S1 §4.2, L87 | The system shall allow multiple functions to be added under one event, including Haldi, Mehendi, Wedding and Reception. |
| URS-009 | S1 §4.2, L89 | The system shall maintain event details, including client information, event date, time, venue and description. |
| URS-010 | S1 §4.2, L91 | The system shall allow the admin to assign photographers and videographers to events or individual functions. |
| URS-011 | S1 §4.2, L93 | The system shall support event statuses such as Enquiry, Follow-up, Hold, Confirmed, Completed and Cancelled. |
| URS-012 | S1 §4.2, L95 | The system shall allow the admin to configure a hold period for unconfirmed bookings. |
| URS-013 | S1 §4.2, L97 | The system shall provide predefined WhatsApp message options for booking confirmation and event communication. |
| URS-014 | S1 §4.2, L99 | The system shall send event reminders to clients and assigned employees before the scheduled event, including a configurable 24-hour reminder. |

### 4.3 Client Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-015 | S1 §4.3, L103 | The system shall allow the admin to create and manage client profiles. |
| URS-016 | S1 §4.3, L105 | Client profiles shall contain name, mobile number, WhatsApp number, email and address. |
| URS-017 | S1 §4.3, L107 | The system shall allow multiple events to be associated with one client. |
| URS-018 | S1 §4.3, L109 | The system shall display client event history, payment history, gallery details and communication history. |
| URS-019 | S1 §4.3, L111 | The system shall allow the admin to record the client's preferred communication language. |

### 4.4 Enquiry Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-020 | S1 §4.4, L115 | The system shall allow the admin to create and manage new client enquiries. |
| URS-021 | S1 §4.4, L117 | The system shall allow enquiries to be converted into confirmed or unconfirmed events. |
| URS-022 | S1 §4.4, L119 | The system shall support follow-up dates and reminders for pending enquiries. |
| URS-023 | S1 §4.4, L121 | The system shall identify and record the source of each enquiry, including website, referral and manual entry. |

### 4.5 Package Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-024 | S1 §4.5, L125 | The system shall allow the admin to create, edit and manage photography packages. |
| URS-025 | S1 §4.5, L127 | Each package shall support package name, description, price and included services. |
| URS-026 | S1 §4.5, L129 | The system shall allow additional services such as drone shoots, extra photographers and additional albums to be configured. |
| URS-027 | S1 §4.5, L131 | The system shall allow the admin to select a package while creating an event or quotation. |
| URS-028 | S1 §4.5, L133 | The system shall automatically calculate the quotation based on the selected package and additional services. |
| URS-029 | S1 §4.5, L135 | The system shall preserve the original package pricing and details for existing bookings when a package is updated. |

### 4.6 Payment Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-030 | S1 §4.6, L139 | The system shall allow the admin to record advance and subsequent payments against an event. |
| URS-031 | S1 §4.6, L141 | The system shall calculate the total received amount and pending amount automatically. |
| URS-032 | S1 §4.6, L143 | The system shall maintain payment history for each event and client. |
| URS-033 | S1 §4.6, L145 | The system shall support payment methods such as Cash, UPI, Bank Transfer and Card. |
| URS-034 | S1 §4.6, L147 | The system shall allow the admin to send payment reminder messages to clients through WhatsApp. |

### 4.7 Expense Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-035 | S1 §4.7, L151 | The system shall allow the admin to record and manage business expenses. |
| URS-036 | S1 §4.7, L153 | The system shall support expense categories such as Travel, Employee, Equipment, Editing, Album, Marketing and Office expenses. |
| URS-037 | S1 §4.7, L155 | The system shall allow expenses to be associated with a specific event or recorded as general business expenses. |
| URS-038 | S1 §4.7, L157 | The system shall allow expense receipts and supporting documents to be uploaded. |
| URS-039 | S1 §4.7, L159 | The system shall provide reports of total expenses and event-wise profitability. |

### 4.8 Employee Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-040 | S1 §4.8, L163 | The system shall allow the admin to create and manage employee profiles. |
| URS-041 | S1 §4.8, L165 | The system shall support different employee types, including Photographer, Videographer and Editor. |
| URS-042 | S1 §4.8, L167 | The system shall allow the admin to assign events and tasks to employees. |
| URS-043 | S1 §4.8, L169 | The system shall restrict employee access according to assigned roles and permissions. |

### 4.9 Task and Editing Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-044 | S1 §4.9, L173 | The system shall allow the admin to create editing tasks and assign them to editors. |
| URS-045 | S1 §4.9, L175 | Each task shall support task name, description, priority and deadline. |
| URS-046 | S1 §4.9, L177 | The editor shall be able to view assigned tasks and their deadlines. |
| URS-047 | S1 §4.9, L179 | The editor shall be able to upload completed photographs. |
| URS-048 | S1 §4.9, L181 | The admin shall be able to review completed tasks, approve work or request revisions. |
| URS-049 | S1 §4.9, L183 | The system shall maintain task status and completion history. |

### 4.10 Photo Gallery Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-050 | S1 §4.10, L187 | The system shall allow the admin to create a separate gallery for each client event or function. |
| URS-051 | S1 §4.10, L189 | The system shall allow photographs and videos to be uploaded to the respective galleries. |
| URS-052 | S1 §4.10, L191 | The system shall generate secure sharing links for client galleries. |
| URS-053 | S1 §4.10, L193–196 | The system shall provide two gallery access options:<br><br>- Full Gallery: The client can view all published photographs without face recognition.<br>- Personalized Gallery: The client can upload a selfie to find photographs matching their face. |
| URS-054 | S1 §4.10, L198 | The system shall allow the admin to configure gallery download and watermark permissions. |
| URS-055 | S1 §4.10, L200 | The system shall allow the admin to extend, revoke or expire gallery access links. |

### 4.11 Face Recognition

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-056 | S1 §4.11, L204 | The system shall allow clients to upload a selfie for face-based photo searching. |
| URS-057 | S1 §4.11, L206 | The system shall identify matching photographs within the authorized event gallery. |
| URS-058 | S1 §4.11, L208 | The system shall display matching photographs to the client through a personalized gallery. |
| URS-059 | S1 §4.11, L210 | The system shall not display photographs from galleries or agencies that the client is not authorized to access. |
| URS-060 | S1 §4.11, L212 | The system shall request appropriate consent before processing facial information. |
| URS-061 | S1 §4.11, L214 | The system shall support deletion of stored facial information and temporary selfie data according to the configured retention policy. |

### 4.12 Album Selection

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-062 | S1 §4.12, L218 | The system shall allow clients to select photographs for album printing and editing. |
| URS-063 | S1 §4.12, L220 | The admin shall be able to configure the maximum number of photographs a client can select. |
| URS-064 | S1 §4.12, L222 | The system shall display the number of selected photographs and the remaining selection allowance. |
| URS-065 | S1 §4.12, L224 | The system shall allow clients to submit their final selections. |
| URS-066 | S1 §4.12, L226 | The system shall allow the admin to review submitted selections and assign editing tasks. |

### 4.13 Gallery Expiry Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-067 | S1 §4.13, L230 | The system shall allow the admin to configure an expiry date for each gallery. |
| URS-068 | S1 §4.13, L232 | The system shall send automatic reminders to clients before gallery expiration. |
| URS-069 | S1 §4.13, L234 | The system shall restrict gallery access after its expiry date. |
| URS-070 | S1 §4.13, L236 | The system shall allow the admin to extend gallery access. |
| URS-071 | S1 §4.13, L238 | Gallery expiration shall not automatically delete the original photographs. |

### 4.14 WhatsApp Automation

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-072 | S1 §4.14, L242 | The system shall support integration with the official WhatsApp Business Platform. |
| URS-073 | S1 §4.14, L244 | The system shall provide predefined message templates for booking confirmation, event reminders, payment reminders and gallery delivery. |
| URS-074 | S1 §4.14, L246 | The system shall allow the admin to send messages manually and configure automatic notifications. |
| URS-075 | S1 §4.14, L248 | The system shall maintain WhatsApp message history and delivery status where available. |
| URS-076 | S1 §4.14, L250 | The system shall prevent duplicate scheduled notifications. |

### 4.15 Multi-language Messages

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-077 | S1 §4.15, L254 | The system shall support message templates in English, Gujarati and Hindi. |
| URS-078 | S1 §4.15, L256 | The system shall allow the admin to maintain translations for predefined message templates. |
| URS-079 | S1 §4.15, L258 | The system shall allow clients to have a preferred communication language. |
| URS-080 | S1 §4.15, L260 | The system shall select the appropriate available message language based on the client's preference. |
| URS-081 | S1 §4.15, L262 | The system shall use the agency's default language or English when the preferred translation is unavailable. |

### 4.16 Referral Management

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-082 | S1 §4.16, L266 | The system shall allow the agency to create and manage referral programs. |
| URS-083 | S1 §4.16, L268 | The system shall generate unique referral codes for clients or referral sources. |
| URS-084 | S1 §4.16, L270 | The system shall track enquiries and bookings generated through referral codes. |
| URS-085 | S1 §4.16, L272 | The system shall allow the admin to configure referral rewards such as fixed amounts, discounts or percentage-based rewards. |
| URS-086 | S1 §4.16, L274 | The system shall maintain referral reward history and redemption status. |

### 4.17 Custom Branding

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-087 | S1 §4.17, L278 | The system shall allow each agency to configure its studio name and logo. |
| URS-088 | S1 §4.17, L280 | The system shall allow the admin to configure brand colours and gallery appearance. |
| URS-089 | S1 §4.17, L282 | The system shall support agency-specific watermarks on photographs. |
| URS-090 | S1 §4.17, L284 | The system shall display agency branding on authorized client-facing gallery pages. |

### 4.18 Website Enquiry Integration

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-091 | S1 §4.18, L288 | The system shall provide an enquiry form integration option for existing agency websites. |
| URS-092 | S1 §4.18, L290 | The system shall allow website visitors to submit enquiries directly to the SaaS application. |
| URS-093 | S1 §4.18, L292 | The system shall automatically create an enquiry record from submitted website forms. |
| URS-094 | S1 §4.18, L294 | The system shall notify the agency admin when a new website enquiry is received. |
| URS-095 | S1 §4.18, L296 | The system shall allow website enquiries to be managed and converted into events. |

### 4.19 Reports and Analytics

| Original ID | Source reference | Original requirement wording |
| --- | --- | --- |
| URS-096 | S1 §4.19, L300 | The system shall provide reports for events, clients, enquiries and employees. |
| URS-097 | S1 §4.19, L302 | The system shall provide revenue, payment and expense reports. |
| URS-098 | S1 §4.19, L304 | The system shall provide event-wise income and expense summaries. |
| URS-099 | S1 §4.19, L306 | The system shall provide reports for pending editing tasks and completed assignments. |
| URS-100 | S1 §4.19, L308 | The system shall provide gallery storage and usage information for agency administrators. |

## 7. Non-functional requirement inventory — original wording

| Original ID | Original category | Source reference | Original requirement wording |
| --- | --- | --- | --- |
| NFR-001 | Security | S1 §5, L314 | The system shall ensure that each agency can access only its own authorized data. |
| NFR-002 | Authentication | S1 §5, L316 | The system shall provide secure login and logout functionality. |
| NFR-003 | Authorization | S1 §5, L318 | The system shall restrict functionality according to assigned user roles and permissions. |
| NFR-004 | Performance | S1 §5, L320 | The system shall support multiple users accessing the application simultaneously without compromising normal application operations. |
| NFR-005 | Scalability | S1 §5, L322 | The system shall support adding new photography agencies without requiring a separate application deployment for every agency. |
| NFR-006 | Availability | S1 §5, L324 | The system shall be designed for reliable access through the internet. |
| NFR-007 | Data Backup | S1 §5, L326 | The system shall support scheduled database and media backups. |
| NFR-008 | Data Privacy | S1 §5, L328 | The system shall protect client photographs, personal information and facial information from unauthorized access. |
| NFR-009 | Usability | S1 §5, L330 | The application shall provide a simple and user-friendly interface. |
| NFR-010 | Compatibility | S1 §5, L332 | The application shall support modern desktop and mobile web browsers. |
| NFR-011 | Audit Trail | S1 §5, L334 | The system shall maintain records of important administrative and business operations. |
| NFR-012 | File Management | S1 §5, L336 | The system shall support secure uploading, storing and downloading of photographs and videos. |

**Analysis:** most NFRs are qualitative. S1 supplies no response-time/concurrency/volume targets, availability percentage, backup schedule/retention, recovery objectives, browser/version matrix, usability measurement or audit-event catalogue. Missing measures are open questions, not permission to substitute arbitrary technical targets. Agency isolation, authentication, authorization, privacy, backup, audit and secure file handling remain explicit requirements even without numerical thresholds.

## 8. Business rules and user acceptance — original wording

### Original §7 business rules

The source's existing 1–14 numbering is retained; these are not newly minted BR/URS IDs.

| Original rule number | Source reference | Original wording |
| --- | --- | --- |
| 1 | S1 §7, L356 | Each photography agency shall have its own independent workspace. |
| 2 | S1 §7, L357 | Every agency shall have an Agency Admin. |
| 3 | S1 §7, L358 | One client may have multiple events. |
| 4 | S1 §7, L359 | One event may contain multiple functions. |
| 5 | S1 §7, L360 | One event may have multiple assigned employees. |
| 6 | S1 §7, L361 | One event may contain multiple payments and expenses. |
| 7 | S1 §7, L362 | One event may contain multiple galleries. |
| 8 | S1 §7, L363 | Clients shall only access galleries through authorized links. |
| 9 | S1 §7, L364 | Album selection shall follow the configured selection limits. |
| 10 | S1 §7, L365 | Editing tasks shall be accessible only to authorized employees. |
| 11 | S1 §7, L366 | Gallery expiry shall control access without automatically deleting original photographs. |
| 12 | S1 §7, L367 | Face recognition shall only search within the authorized gallery. |
| 13 | S1 §7, L368 | WhatsApp communication shall follow applicable provider policies and recipient consent requirements. |
| 14 | S1 §7, L369 | All financial transactions shall maintain an appropriate history. |

### Original §9 acceptance conditions

These conditions describe eventual product acceptance. No condition is asserted satisfied by the existing technical skeleton or security-foundation closure.

| Original condition number | Source reference | Original wording |
| --- | --- | --- |
| 1 | S1 §9, L394 | Agency registration and authentication are working. |
| 2 | S1 §9, L395 | Tenant-level data isolation is verified. |
| 3 | S1 §9, L396 | Client and event management functions are operational. |
| 4 | S1 §9, L397 | Calendar and employee assignments are working. |
| 5 | S1 §9, L398 | Payments and expenses are calculated correctly. |
| 6 | S1 §9, L399 | Gallery sharing and album selection are functioning. |
| 7 | S1 §9, L400 | Role-based permissions are verified. |
| 8 | S1 §9, L401 | Required integrations are tested. |
| 9 | S1 §9, L402 | All critical functional requirements pass their corresponding test cases. |
| 10 | S1 §9, L403 | No critical security or data-isolation defects remain. |

“Critical functional requirements” (§9 condition 9) are not identified or prioritized elsewhere. Agency registration (§9 condition 1) is an explicit acceptance need with no detailed numbered functional requirement. Both need clarification; neither is silently removed or expanded into an implementation design.

## 9. Business workflows — evidence and unresolved sequencing

The following are **interpretive workflow groupings** of explicit actions, not finalized state machines, mandatory ordering, API operations or module ownership.

| Workflow grouping | Explicit supporting actions / IDs | Unresolved details |
| --- | --- | --- |
| Enquiry to booking | Website/manual/referral source; follow-ups; conversion to confirmed/unconfirmed events; event functions/status/hold; package/quotation selection (URS-005–029, URS-091–095) | Enquiry versus event lifecycle, permitted transitions, conversion rules, hold expiry and booking conflicts. The status list does not establish an Enquiry → Follow-up → Hold → Confirmed sequence. |
| Booking financial records | Preserve historical package pricing; record payments; compute received/pending amounts; retain history; record event/general expenses and profitability (URS-029–039, §7 rule 14) | Calculation basis, currency/rounding, adjustments, allocation, retention and the line between current reports and future advanced reporting. |
| Assignment and editing | Assign staff to events/functions/tasks; editors view tasks/upload completed photographs; admin approves or requests revisions; keep history (URS-010, URS-040–049, URS-066) | Conflict rules, workflow statuses, upload authority, revision lifecycle and selection-to-editing relationship. |
| Gallery delivery and access | Upload media; issue secure links; configure downloads/watermarks; choose full/personalized access; extend/revoke/expire access (URS-050–055, URS-067–071) | Client identity, link recipients/lifetime, permission changes, download restrictions and published/unpublished criteria. Expiry must not automatically delete originals. |
| Personalized face search | Selfie upload, authorized-gallery matching, personalized results, consent and configured facial/selfie deletion (URS-053, URS-056–061; §7 rule 12) | Match thresholds, no-match/false-match handling, retention parameters, provider choice and how consent is recorded. Face matching is not specified as an identity/authentication substitute. |
| Album selection | Configure maximum selection, show counts/allowance, final client submission, admin review and editing assignment (URS-062–066) | Reopening/locking selections, concurrent changes, gallery expiry interactions and whether selections can span functions/galleries. |
| Notifications and preferred language | Event/expiry reminders, manual/automatic WhatsApp templates, delivery history where available, duplicate prevention, preferred language and fallback (URS-013–014, URS-019, URS-034, URS-068, URS-072–081) | Time zone and scheduling changes, fallback precedence, duplicate definition, retries/provider failures and consent lifecycle. |
| Referrals and agency presentation | Codes/source tracking, configurable rewards/history/redemption; agency name/logo/colours/watermarks on authorized galleries (URS-082–090) | Attribution, reward eligibility/calculation/redemption, branding permissions and storage limits. |
| Reporting | Dashboard counts, client/payment/gallery/communication history, revenue/expense/profitability/task/storage reports (URS-001–004, URS-018, URS-039, URS-096–100) | Definitions, date ranges, report visibility, status inclusion and treatment of historical/corrected financial records. |

## 10. Security, privacy and record integrity

| Explicit requirement theme | Source evidence | Clarification still required |
| --- | --- | --- |
| Agency/user access boundaries | §1, §3, §7 rules 1–2/10; URS-043, URS-059; NFR-001/002/003/008 | Role/permission matrix, multi-agency identity behavior, Super Admin exceptions and client authentication model. |
| Secure gallery access | URS-052–055, URS-059, URS-067–071; §7 rules 8/11/12 | Link authorization and revocation semantics, publication/download permissions and expiry timing. Full Gallery explicitly exposes all published photographs to an authorized client without face search. |
| Facial information and selfies | URS-056–061; NFR-008 | Consent wording/record/revocation, retention duration, deletion scope, jurisdictions and provider handling. These are not supplied defaults. |
| Secure media and supporting uploads | URS-038, URS-047, URS-051; NFR-012 | Allowed actors/types/sizes, access checks, storage/access lifecycle and malware/abuse handling policy. No concrete upload-limit or scanning product is selected. |
| Communication consent and provider policy | §7 rule 13, URS-072–076 | Consent lifecycle, template/provider approval responsibilities and failure handling. |
| Financial and historical integrity | URS-005, URS-029, URS-032, URS-049, URS-086; §7 rule 14; NFR-011 | Event deletion/retention rules, historical correction policy, exact audited operations and audit retention. No ledger, deletion schema or retention period is chosen. |
| Backups and audit | NFR-007/011 | Backup schedule, retention, restoration objectives/testing and protection of private data within backup/audit copies. |

Gallery expiry controls access and does not itself authorize deletion of original media (URS-071). Deletion of facial information/temporary selfies follows a separately configured policy (URS-061). These statements concern different data/lifecycles; their interaction requires clarification, not a presumed contradiction or one universal retention rule.

## 11. External integrations and constraints

| Original integration | Original purpose | Source reference / unresolved detail |
| --- | --- | --- |
| WhatsApp Business Cloud API | Automated client and employee communication | S1 §6 L346; official platform also required by URS-072. Account ownership, credentials, provider API/version, consent and delivery-error behavior are unspecified. |
| Cloudflare R2 / AWS S3 | Photograph and video storage | S1 §6 L347. The slash names options without selecting one or specifying regions, budgets, quotas, lifecycle or backup arrangements. |
| Python Face Recognition Service | Selfie-based photo matching | S1 §6 L348. Mandatory production topology/provider versus benchmark candidate is unresolved against ADR-005. |
| Existing Agency Websites | Enquiry form integration | S1 §6 L349; URS-091–095. Embedding/integration format, agency routing and abuse prevention are unspecified. |
| Email Service | Account, notification and communication emails | S1 §6 L350. Provider, exact triggers/templates and delivery/error expectations are not enumerated by the numbered functional requirements. |

**Explicit technical constraints:** S1 metadata identifies Laravel, Vue.js, PostgreSQL and cloud-based SaaS. It specifies multi-agency separation and the named integration landscape. S1 does not prescribe PHP/Laravel/Vue versions, deployment topology, an API version/contract, repository classes, database tables, a queue product, a mobile-app implementation or a face-recognition model/license.

**Explicit business constraints:** agency-scoped authorized access, assigned staff access, historical booking prices, payment/financial history, configured selection limits, access expiry without automatic original-photo deletion, authorized-gallery-only face search, consent/retention and applicable WhatsApp policies/recipient consent.

**Missing planning constraints:** budget, release priorities, delivery dates, volumes, storage/face-compute costs, jurisdiction, retention durations, recovery/service levels and responsible named approvers. No assumptions are adopted to fill them.

## 12. Comparison with all five accepted ADRs

All five records remain **Accepted, dated 2026-11-22**; neither those records nor S1 is modified.

| Accepted ADR | Alignment with explicit URS | Difference / clarification; no new decision |
| --- | --- | --- |
| [ADR-001: API-first modular monolith](../architecture/decisions/ADR-001-modular-monolith.md) | Laravel/cloud SaaS metadata and NFR-005's no-separate-deployment-per-agency requirement are compatible with one modular application. Business capabilities exist to study. | S1 does not mandate modular monolith versus services. API-first/module ownership are approved architecture, not inferred source requirements. The 20 scope entries are not automatically 20 modules; boundaries remain open. |
| [ADR-002: domain repository contracts](../architecture/decisions/ADR-002-domain-repository-pattern.md) | No numbered requirement contradicts domain-specific persistence boundaries, Eloquent implementations or tenant-aware workflows. | S1 is silent on repositories, Actions, Services and DTOs. The ADR supplies approved implementation guidance; it does not create business functionality or require one CRUD repository per model. |
| [ADR-003: same-repository Vue and versioned APIs](../architecture/decisions/ADR-003-laravel-vue-api-first.md) | Laravel/Vue metadata, secure authentication NFR-002 and modern desktop/mobile web NFR-010 align. Future mobile application in §8 is compatible with future API consumers. | Same repository, versioned REST and Sanctum are approved extra detail, not explicit S1 statements. Future mobile compatibility does not promote a mobile application into current scope. Browser authentication mode and API resource contracts remain unresolved. |
| [ADR-004: PostgreSQL shared-database multi-tenancy](../architecture/decisions/ADR-004-shared-database-multi-tenancy.md) | PostgreSQL metadata, separate agency accounts/data in §1, independent workspaces in §7 and NFR-001/003/005/008 align with logical tenant isolation. | Independent workspaces do not explicitly require separate physical databases. Multiple memberships per user are explicit in the ADR but not detailed in S1; membership selection/lifecycle and Super Admin authority need clarification without discarding the approved multi-membership direction. |
| [ADR-005: provider-neutral benchmark](../architecture/decisions/ADR-005-face-recognition-provider-benchmark.md) | URS-056–061 require face search with authorization, consent and deletion; the ADR adds privacy/licensing safeguards and evidence before production selection. | **Potential constraint conflict:** S1 §6 names a Python service, while the ADR requires benchmarking AWS Rekognition against a commercially licensed self-hosted Python model before choosing a provider. Whether Python is mandatory in production or a candidate/boundary is unresolved. The ADR's contextual word “proposed” also must not erase face recognition from S1's current scope. No benchmark is claimed performed and no provider is selected here. |

No explicit incompatibility is established for ADR-001–004. The Python-service wording is a genuine clarification item for ADR-005, not a silently resolved provider decision. Product Name “TBD” versus the separately approved Pixera brand is a document-governance discrepancy, not a reason to rewrite the source. Any confirmed requirement/architecture conflict requires an explicit owner decision and controlled source/ADR change in a separately authorized task.

## 13. Initial Open Questions

Q labels below are analysis references only, **not original requirement IDs**. They record unresolved decisions rather than newly required features or accepted defaults.

| Question | Source / affected decision | Clarification or approval needed |
| --- | --- | --- |
| Q-01 Source governance | S1 metadata / §10 | What is the original issue date, who can approve v1.0, and when will the blank signatures/dates be completed? Where should a controlled canonical copy be preserved? Product Name TBD remains unchanged until an authorized source revision. |
| Q-02 Initial-release scope | §2/4/8/9 | Which requirements are critical for initial acceptance, and what release priorities apply? Confirm face recognition's current-scope commitment. Do any future enhancements actually move into scope? No promotion is assumed. |
| Q-03 Agency onboarding | §9 condition 1; §3 | Who registers/approves an agency, how is its first Agency Admin established, and what account lifecycle is intended? Registration is explicit but lacks a detailed numbered workflow. |
| Q-04 Roles and agency memberships | §3; URS-043; NFR-001/003; ADR-004 | Define “admin,” detailed permissions, Super Admin cross-agency/support powers, multiple-membership selection and membership lifecycle. Do not assume unlimited platform access or one agency per user. |
| Q-05 Client and gallery identity | URS-052–055/059; §7 rule 8 | Are clients account-authenticated, link-authenticated or both? Define link recipients, revocation, publication, download/watermark permissions and the relation between link and gallery expiry. |
| Q-06 Event lifecycle | URS-005–014/020–023 | Clarify enquiry-to-event conversion, allowed status transitions, hold timing/expiry, assignment conflicts and timing changes. Are event/function types fixed examples or agency-configurable? |
| Q-07 Finance and historical integrity | URS-024–039; §7 rule 14; §9 condition 5 | Define quotation/received/pending/profit calculations, currency/rounding, adjustments, event/general expense allocation, historical pricing and record-retention rules. Recording a payment method does not authorize an online gateway or storage of card credentials. |
| Q-08 Financial/reporting scope | URS-001–004/018/039/096–100; §8 | Define metric/status/date-range visibility and the boundary between current financial reports and future advanced financial reporting. |
| Q-09 Editing/selection lifecycle | URS-044–049/062–066 | Specify editing statuses/revisions, selection submission/reopening/locking, how limits are scoped and what concurrent changes or expiry mean. |
| Q-10 Face-provider conflict | §6 Python row; ADR-005 | Is Python a mandatory production service, an orchestration boundary or the self-hosted benchmark candidate? Preserve the approved comparative benchmark and provider-neutral direction until this is clarified. |
| Q-11 Face-search acceptance | URS-053/056–059; ADR-005 | Define benchmark dataset/quality/false-match thresholds and user handling of no-match/uncertain results. Do not treat a matching face as proof of access authorization. |
| Q-12 Consent and retention | URS-060/061/071; NFR-008; §7 rules 11/13 | Define facial/selfie consent and withdrawal, retention/deletion durations/scope, jurisdictions, backup interactions and WhatsApp consent responsibilities. Original-photo expiry is not automatic deletion. |
| Q-13 Media constraints | URS-038/047/051/054; NFR-012 | Which roles may upload each media type, and what limits, publication/download controls and storage/usage expectations apply? No video face-recognition processing or file limit is inferred. |
| Q-14 Notifications | URS-013/014/034/068/072–076 | Define scheduling time zones/rescheduling, reminder timing, what constitutes a duplicate, delivery-status availability, bounded retry/failure handling and responsibility for official-platform templates/accounts. |
| Q-15 Language coverage | URS-019/077–081 | Which channels/templates need all three languages, how is client preference maintained, and does agency default or English take precedence? Is UI localization separately intended? |
| Q-16 Referral rules | URS-082–086 | Define attribution, code uniqueness scope, eligibility, reward calculation, redemption and history. No reward approval/payment workflow is assumed. |
| Q-17 Agency presentation | URS-087–090; §8 | Define allowed branding controls and permissions while keeping custom agency domains/website builder in future scope unless explicitly promoted. |
| Q-18 Integration contracts | §6; URS-072/091–095 | Select/clarify media storage options, email triggers/provider, website integration/agency routing and external failure/authentication expectations. No protocol/schema is finalized here. |
| Q-19 Measurable NFRs | NFR-004/005/006/009/010 | Supply concurrency/volume/response goals, service availability, usability criteria and supported browser/device versions; S1's qualitative wording is not a measurable acceptance target. |
| Q-20 Backups and audit | NFR-007/011; §7 rule 14 | Define backup schedules/retention/recovery objectives and restore verification; identify important audited operations, readers and retention/integrity expectations. |
| Q-21 Architecture details not supplied by URS | ADR-001–004 | Resolve later module ownership, Vue conventions, authentication mode, API compatibility and tenant-context UX through their authorized planning phases, not this study. Existing accepted architecture is retained. |

## 14. Status, blockers and phase boundary

**Phase 0.4.1 study is complete.** The original is available, fully read and fingerprinted; 100 functional and 12 non-functional IDs are preserved with verbatim wording/source references; all five accepted ADRs were compared.

There is **no source-availability blocker for this study**. Formal URS approval/date, portable canonical source storage, measurable acceptance criteria, detailed workflows/permissions and the Python/provider clarification remain open planning/approval matters. They block confidently finalizing affected designs, not documenting the present draft. The original local attachment and empty repository placeholders are preserved.

No business implementation, dependency installation, database operation, module/scaffold, schema or API contract was created. Existing private files, PostgreSQL safety guards and approval state are untouched. PostgreSQL live verification and hosted CI remain deferred; this document does not verify them or any §9 business acceptance condition. Documentation-only verification checks inventory/source equality, local references, preserved source/ADRs and whitespace; application tests are not rerun for this Markdown-only change.

**Stop at Phase 0.4.1. Phase 0.4.2 has not begun.** This document does not populate the traceability matrix, finalize acceptance tests or resolve Q-01–Q-21.
