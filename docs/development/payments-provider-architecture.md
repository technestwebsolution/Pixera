# Payments provider architecture

Status: owner-required architecture recorded on 2026-12-08. Razorpay is the selected **future** gateway. The structures and service names below are proposed implementation boundaries, not installed services, migrations or activated functionality. This document does not authorize gateway implementation or local runtime activation.

Follow [ADR-001](../architecture/decisions/ADR-001-modular-monolith.md), [ADR-002](../architecture/decisions/ADR-002-domain-repository-pattern.md), [ADR-004](../architecture/decisions/ADR-004-shared-database-multi-tenancy.md) and the [shared workflow](ai-agent-workflow.md). Preserve existing identity, client, quotation and Event records.

## Current delivery update — 2026-12-09

The owner subsequently authorized the manual [Payments and Receipts implementation](payments-module.md). That record supersedes the earlier no-ledger source inventory below. Local activation is blocked by verified-backup access; future gateway/WhatsApp integrations remain excluded. The provider description below remains architectural guidance, not an installed adapter.

## Historical source evidence

The Finance module currently implements [Quotations](quotations-module.md). `QuotationCalculator` calculates proposal amounts in integer currency minor units; quotation instalments describe a commercial schedule, not money received. `AcceptedQuotation` exposes an immutable commercial snapshot to Bookings. It does not record payments.

`Bookings/Services/ProjectReads.php` returns `tracking_available: false` and null received/outstanding amounts for the Payments section. Quotation options return `receipts_available: false`. No authoritative payment ledger, allocation service, receipt service or gateway adapter exists in this checkout at this checkpoint. These unavailable states must remain truthful until the separately specified Payments and Receipts implementation is delivered and verified.

## Core ownership and identifiers

Finance must own one authoritative ledger, allocation workflow and receipt generation workflow. Bookings and other modules consume scoped public Finance contracts; they must not maintain competing received/balance totals or write ledger tables directly. Existing quotation calculations remain provider independent. A quotation acceptance, Event confirmation, scheduled instalment or browser success callback is not evidence of receipt of money.

Use stable internal UUID payment IDs that never change when a provider is added. Keep human-readable payment/receipt numbering separate from identity. Carry the agency ID through every ledger entry, allocation, receipt, provider connection, transaction reference and processing operation. Database uniqueness and composite parent constraints must enforce agency ownership alongside application authorization.

| Concept | Meaning | Example |
| --- | --- | --- |
| Payment method | How money moved | Cash, bank transfer, UPI, card; exact supported vocabulary comes from the Payments brief |
| Payment source | How the record entered Pixera | Manual or an external gateway |
| Provider | External integration identity, when relevant | Razorpay, only after future authorization |
| External reference | Evidence or provider identifier | Manual bank reference or provider transaction reference, stored separately |

A manually recorded UPI or card payment remains manual even if the owner supplies a reference. Never infer gateway verification from its method or free-text reference. Provider fields must be optional for manual recording; recording, allocating, retrieving and generating receipts for manual payments must work with no provider connection, credentials or network access.

## Proposed shared posting boundary

Use a focused Finance posting operation shared by manual recording and future verified provider processing. It accepts a verified actor/system context, agency, stable operation key, amount, currency, method, source, payment date, permitted allocation targets and evidence reference. Provider-specific payloads do not enter financial calculation code.

Within one database transaction:

1. Recheck agency membership/capability, target ownership and revisions. A future system worker uses a verified scoped connection rather than impersonating an administrator.
2. Resolve the agency-scoped idempotency key and canonical payload hash. A matching retry returns the original outcome; a changed payload using the same key fails with a conflict.
3. Lock the relevant financial records in consistent order, validate positive bounded integer minor-unit amounts and matching currencies, and enforce the approved allocation and balance rules under concurrency.
4. Persist the payment, allocations, receipt identity/snapshot when required, and safe audit evidence atomically. Unique constraints protect against simultaneous duplicate submissions; a failed transaction leaves no partial receipt or allocation.
5. Render receipt files through the same receipt service after commit, using retryable work keyed by receipt identity. A rendering failure must not repost a payment or consume another receipt number. Preserve private, agency-authorized retrieval.

The main Payments brief must settle supported allocation targets, overpayments, unallocated balances, receipt timing/numbering, corrections and refund authority. Do not invent those policies here. Store receipt snapshots and correction/reversal links so later edits cannot silently change historical evidence. Never overwrite or delete posted money movements to represent a refund.

Financial arithmetic uses validated integers in currency minor units with explicit precision, bounded totals and defined rounding. No binary floating-point arithmetic, provider fee deduction, currency conversion or provider status mapping belongs in the balance calculator. Allocations may not exceed the payment's available amount; cross-agency and cross-currency allocations fail closed. Gross customer receipts, provider fees and bank settlement amounts are separate concepts.

## Future provider boundary — no implementation now

Keep gateway data in associated records rather than requiring provider columns throughout the core ledger. Proposed connection records identify an agency and provider; secrets, if ever authorized, use private secret storage and never appear in APIs, audit payloads or logs. Proposed transaction records reference the scoped connection and internal payment, preserving provider transaction/order references, currency, gross amount, verification state and reconciliation evidence.

External reference uniqueness must include the agency, provider connection and reference kind. References may arrive before a payment is posted; failed or pending attempts must not create a paid ledger entry. Do not deduplicate legitimate manual payments by amount/date or assume a manually entered reference is a verified provider transaction. Mapping any pre-existing manual entry to a gateway transaction requires an explicit reviewed reconciliation workflow.

The future adapter translates provider evidence into normalized results. Finance retains allocation, amount, currency, posting, numbering, receipt and reversal rules. Adapter contracts should be created only with a real authorized caller; no unused SDK wrapper, forwarding service, dormant endpoint or speculative provider scaffold is needed now.

Future processing sequence:

1. Verify provider authenticity using the authorized connection and the original evidence. A browser callback alone cannot mark a payment paid.
2. Resolve the tenant from trusted connection/transaction mapping, never a payload-supplied agency ID. Check the expected transaction, amount, currency and valid lifecycle transition.
3. Claim the scoped provider event/reference using database uniqueness. Duplicate, delayed or out-of-order events must not repost money or downgrade a terminal outcome.
4. Call the same Finance posting operation using a stable provider-derived idempotency key. Record the processed outcome atomically; publish retryable follow-up work only after commit.
5. Reconcile verified transactions and settlement evidence against ledger entries without silently editing financial history. Surface mismatches for authorized review.

Future webhook processing will need signature verification, bounded payload retention, replay handling, secret rotation, retries and safe logging. This is an architectural requirement only: **no webhook routes are registered now**. Future refunds need their own scoped idempotent operation, verification and reconciliation. A provider refund request is not a completed financial refund; confirmed outcomes use linked ledger reversals and approved allocation/receipt correction rules.

## Isolation and acceptance coverage

When implementing Payments, meaningful regression coverage must prove:

- Manual recording, allocation and receipt retrieval work without any provider configured or contacted.
- Method and source are stored independently; manual references cannot spoof verified provider status.
- Matching retries return the same payment/receipt; changed-payload retries conflict; concurrent submissions cannot double post or over-allocate.
- Wrong-agency parents, stale agency context, revoked membership, insufficient permissions and stale revisions cannot read or mutate financial data.
- Currency/precision validation, allocation bounds, atomic failure and receipt-render retries preserve financial invariants.
- Future verified provider posting uses the same ledger, allocation and receipt services, with duplicate/unverified/mismatched/out-of-order evidence handled safely. These adapter cases become executable with the separately authorized integration.
- Refunds, corrections and reconciliation preserve original evidence and tenant boundaries under retries.

PostgreSQL concurrency verification remains subject to the existing isolated-test approval guard; keep `PGSQL_TEST_APPROVED=no` unless explicitly authorized otherwise. SQLite tests alone do not prove PostgreSQL race handling.

## Explicit exclusions and remaining work

Do not install a Razorpay SDK, request credentials, create accounts, implement checkout/payment links, register webhooks, initiate transactions or display nonfunctional Razorpay controls. No provider feature flag or private configuration is changed by this design. Manual payment recording must never depend on Razorpay availability.

The main Payments and Receipts prompt is needed to implement its business workflows and schema. This addition preserves existing approvals but does not broaden their scope. Razorpay implementation and activation require a separate explicit future task; its current API and security requirements must be verified then.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
