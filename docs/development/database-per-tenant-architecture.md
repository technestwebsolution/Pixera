# Database-per-tenant architecture

Owner direction: accepted 2026-12-08 in [ADR-006](../architecture/decisions/ADR-006-database-per-tenant.md). Source implementation, isolated verification, local activation, browser verification and owner acceptance are separate milestones. See [ownership inventory](tenant-table-ownership.md), [provisioning](tenant-provisioning.md), [migrations](tenant-database-migrations.md), [recovery](tenant-backup-recovery.md) and [security testing](tenant-security-testing.md).

## Persistence boundaries

The existing `pixera` database becomes central. Users, passwords, agencies, memberships, roles, invitations, platform administration, personal preferences, sessions, queues and cache remain authoritative there. No identity is duplicated in a tenant. Twenty-six current business tables move to a dedicated physical PostgreSQL database per agency. `identity_audit_events` retains security evidence and a searchable business projection; durable business facts and their publication outbox live in each tenant. The historical mixed source is retained unchanged.

`TableOwnership` is the executable allowlist. `TenantDatabase` explicitly routes business persistence; identity models retain the central default. Settings business models use `UsesTenantConnection`. Unknown tables fail rather than guessing ownership. SQL tenant schema retains internal foreign keys, UUIDs, revisions, money integers, unique/idempotency constraints and additional agency checks. Cross-database foreign keys to central identities cannot exist: services revalidate central references and membership before writes. Tenant import/restore additionally validates historical actor/membership references.

No distributed transaction is claimed. Business mutations hold the central agency row lock while committing the tenant transaction; maintenance drains that lock before blocking subsequent writes. Central authorization is checked freshly. Audit facts and outbox commit together in the tenant, then publication runs after both connections leave their transactions. A central projection failure cannot remove the tenant fact; the operator publisher retries idempotently by audit UUID. Future operations with central side effects require their own durable saga/outbox and reconciliation policy.

## Resolution and API

`RequestMemberContext` binds a freshly authorized actor. Scoped `TenantContext` verifies registry readiness, schema version, approved placement, generated database identity and secret reference, connects with that physical database's restricted runtime role, and checks the database marker. It never changes the global default connection. Request middleware clears before and in `finally`; job scope does the same. Tenant reads never fall back to another database when enabled. Legacy fallback exists only for pre-cutover compatibility/tests; central production runtime must have no legacy business DML grants, so turning off the flag after cutover fails closed.

Existing URLs, Vue components, payloads and agency header remain. Safe `tenant` status metadata is additive. Business writes additionally require `X-Pixera-Tenant-Generation`, learned from `/api/v1/me` or dashboard. Old external clients must adopt that header. Control-plane reads refresh it; frontend versions never regress on late responses. After restore stale writes/jobs fail and cache namespaces change. Unready agencies see the reusable availability card without starting business requests. Authentication design and existing business layouts remain intact.

## Queues, cache and storage

Central mail/lifecycle work remains central. The dedicated provisioning worker reads a durable central operation and resolves secrets only in its privileged console process. Future business jobs carry actor/agency, operation/entity/revision and generation, use `TenantJobScope`, and reauthorize; do not serialize credentials or Eloquent tenant models. Every scope clears connections even on exceptions. Current business services do not introduce a background financial pipeline.

Existing authentication/rate-limit/cache infrastructure remains central. New business cache and lock keys must use `TenantContext::namespace`, which includes agency and recovery generation. Do not flush all caches on an agency switch or restore. Existing business modules largely read fresh data; do not add speculative caching.

Private files stay on configured disks in generated agency paths. Database isolation does not authorize downloads: existing module policies and selected-tenant metadata checks remain mandatory. Backups collect referenced logos/covers/quotation/Event files with checksums. Large photo/video storage remains outside PostgreSQL.

## Limits and future modules

All currently implemented Settings, CRM, Quotations, Events/Bookings and Workforce persistence uses the split; Payments/Receipts, Tasks, Cash Book, Galleries, Partners and AI business tables do not yet exist and must use tenant migrations when implemented. No placeholder tables or Razorpay SDK/checkout/webhooks are created.

Future gateway connection ownership and trusted provider-to-agency routing belong to controlled central infrastructure with private credential references; monetary ledgers, allocation, receipt, reconciliation and refund records belong to tenants. Provider method/source remain distinct and manual recording independent. Route verified external events through trusted mapping, then tenant generation/idempotency checks and the same provider-independent ledger services.

A connection per active agency request plus central authorization increases connection pressure. Database count, migrations, backups and operational inventories scale with agency count. PostgreSQL databases on one server still share CPU, memory, WAL and failure domain. Cross-agency reporting requires explicit authorized projections, never unrestricted platform browsing. Registry placement is extensible but current provisioning/backup operations intentionally support only the reviewed local placement; multi-server operations need a separately reviewed placement adapter and secret boundary. No pooling or production HA infrastructure has been installed.
