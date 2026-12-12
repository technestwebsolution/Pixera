# Tenant provisioning

See [architecture](database-per-tenant-architecture.md) and [ADR-006](../architecture/decisions/ADR-006-database-per-tenant.md).

Registration creates central identity, agency, administrator membership/roles, immutable logical tenant UUID, pending registry mapping and durable provisioning operation in one central transaction. After commit it queues an encrypted `ProvisionTenantDatabase` job on central `tenant-provisioning`. If enqueue fails, the operation remains pending for the worker's bounded scan. No web request runs CREATE DATABASE.

The physical name is `pixera_tenant_<32 generated UUID hex characters>`, runtime role `pixera_tr_<same physical suffix>`. A restore preserves logical tenant identity while generating a new physical name and secret reference. Never accept database, role, placement or secret names from a browser. No agency display names appear in SQL identifiers.

Provisioning uses a session advisory lock, row locks and expiring durable lease. It moves pending → provisioning → migrating → verifying → ready, or failed with sanitized reason. Resources must have an exact `pixera-tenant:<logical UUID>` ownership comment before reuse. An unmarked collision stops; nothing is dropped. SQL schema migration and marker initialization are transactional with their own lock/checksum ledger. Duplicate ready jobs return without recreation. A crash between resource creation and its ownership comment requires operator inspection, not automatic adoption.

Operational identity separation: central runtime and tenant runtime have no superuser/CREATEDB/CREATEROLE/schema CREATE/TEMP permissions. Only the restricted dedicated provisioning identity has CREATEDB/CREATEROLE and membership of the restricted migration owner; this powerful identity must not run web/business workers. Migration owns tenant objects; backup has SELECT. PUBLIC CONNECT and schema CREATE must be reviewed and revoked for Pixera databases. SCRAM authentication must cover scoped Pixera databases/roles; password tests are meaningless under host trust. A subsequent runtime-only reject rule denies unrelated databases even where PostgreSQL PUBLIC grants CONNECT; operational roles retain their explicitly reviewed access.

Local secrets use APP_KEY authenticated encryption in owner-only UUID files (0700 directory/0600 files). Ordinary registry rows contain references only. This protects at-rest files, not hostile code running as the same OS user with APP_KEY. Production requires an external secret manager, per-service identities, isolated worker OS permissions, TLS verification, rotation and monitored access. Back up the unchanged APP_KEY privately for recovery; never put it in source or command arguments.

Private operator metadata holds reviewed target and secret references, not passwords. The wrapper verifies restricted central runtime and target, then passes privileged references only to an allowlisted console child:

```sh
php scripts/tenant-operations.php tenants:provision --agency=AGENCY_UUID
php scripts/tenant-operations.php tenants:provision --pending --limit=10
php scripts/tenant-operations.php tenants:work
```

The worker scans bounded operations with fewer than three attempts and recovers expired leases; manual authorized platform retry resets attempts and records the prior count/reason. A durable worker supervisor/restart policy and alerting are mandatory for production. Local terminal workers do not survive machine restarts unless separately configured. Queue retry_after must exceed the 600-second worker timeout (local activation uses 700 seconds).

Platform status exposes availability/schema/generation/last verification/backup and sanitized failure code, never connection credentials or database names. Platform permission to retry provisioning does not grant business access. Maintenance, suspended and incompatible tenants remain unavailable. Health is the last successful verification, not a continuous live probe.
