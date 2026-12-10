# ADR-006: Dedicated PostgreSQL database per agency

- Status: Accepted architecture direction; implementation and operational acceptance tracked separately.
- Date: 2026-12-08.
- Authority: owner's “Complete database-per-tenant architecture implementation and local activation” request, sections 1 and 4.
- Supersedes: ADR-004's shared business database decision. Historical ADR-004 rationale and security requirements are preserved.

## Decision

Retain the API-first Laravel modular monolith, Vue frontend and global identity. Keep authentication, agency membership, authoritative roles/permissions, invitations, platform administration and shared infrastructure in one central PostgreSQL database. Every agency receives a dedicated physical PostgreSQL database for its business records. Preserve agency UUIDs in business tables and use immutable registry mappings, generated opaque database names and restricted runtime roles. See the [complete ownership inventory](../../development/tenant-table-ownership.md).

The default connection remains central. Business persistence resolves an explicit tenant connection only after fresh central membership and authorization checks. Missing, unready, suspended, incompatible or incorrectly identified tenant databases fail closed. No shared-business fallback is permitted after tenancy activation. A disabled rollout flag supports verification of the pre-cutover application, not recovery by silently selecting legacy tables.

## Provisioning and security

Registration commits central identity/directory records, a pending tenant registry entry and a durable provisioning operation together. A separately restricted worker creates the database and runtime role, applies the reviewed tenant schema, initializes defaults, verifies database/agency identity, schema and permissions, then marks it ready. Database creation is not atomic with registration. Retries must verify ownership and must never delete resources merely because names already exist.

Web and ordinary business workers must not possess database/role creation privileges or schema ownership. Provisioning, migration and backup identities are distinct operational roles. Local secret files must be authenticated-encrypted with the existing application encryption infrastructure, private and excluded from tenant media exports. Production requires an external secret manager and separate worker/OS access controls; local same-user filesystem separation is not equivalent to a production security boundary.

## Relationships and consistency

Keep all tenant-local business relationships and foreign keys inside the agency database. Central actor/member references remain stable external identifiers validated against central authority. Directory projections, if needed, are not independently editable identities or authorization sources.

Business writes, numbering, conflict checks and business audit facts commit in one tenant transaction. Central authorization locks may be held while an authorized tenant operation runs: a revocation that obtains the central lock first denies that operation; an already authorized operation completes before the revocation obtains that lock. Establish a consistent central-before-tenant lock order. Do not claim that committing two database connections is an atomic distributed transaction. Cross-database mutations require an explicit outbox/reconciliation workflow.

## Operations

Maintain separate central and tenant migration sets, independent migration ledgers, schema compatibility checks, per-tenant migration locking and bounded canary/fleet upgrades. Tenant jobs carry agency and operation identity plus recovery generation, never credentials; resolve and clear context for every attempt. Cache keys/locks include agency and recovery generation. Private media remains agency-scoped and requires authorized access independently of database placement.

Independent recovery restores into a new database, verifies identity, schema, reference integrity, counts/hashes, money/numbering and matching media, then switches a fenced registry generation under controlled maintenance. Keep original shared records recoverable and prevent new runtime writes to legacy business tables. A rollback after new tenant writes requires verified reverse synchronization or forward repair.

## Trade-offs and acceptance

This improves database credential isolation and per-agency logical backup/restore boundaries, at the cost of connection pressure, fleet migrations, provisioning/recovery complexity, central-reference reconciliation and cross-agency reporting projections. Databases sharing a PostgreSQL cluster still share infrastructure failure and resource domains. Do not claim inherent query-speed improvements.

Acceptance requires actual restricted-role PostgreSQL tests, two automatically provisioned synthetic agencies, central authorization and worker-cleanup tests, migration/restore rehearsal, record/media preservation, existing regressions, local activation and authenticated responsive browser verification. Razorpay remains deferred; future provider integrations must use the authoritative tenant Finance ledger.
