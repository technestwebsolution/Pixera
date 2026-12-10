# Central and tenant migrations

See [ownership](tenant-table-ownership.md) and [recovery](tenant-backup-recovery.md).

Historical root migrations describe the original installation and are retained for isolated regression/bootstrap use. They must not be replayed into tenant databases. The only new central migration in this upgrade is `2026_12_08_063015_create_tenant_database_registry.php`; it creates registry/provisioning metadata and references the existing agency, without moving or dropping historical tables. Apply only that reviewed path on the verified central target with migration credentials. Never run migrate:fresh/refresh/reset against central or active tenants.

Tenant schema lives in `database/tenant-migrations/0001_business_schema.php`, returning the reviewed SQL payload, with its own payload SHA256/version ledger `tenant_migrations`. It was derived from actual PostgreSQL business schema and retains tenant-local FKs/constraints/indexes. Removed cross-database FKs are enforced through central authorization/reference services. `TenantMigrations` uses advisory transaction locking, timeout bounds, atomic initialization and identity/generation markers. A previously applied checksum mismatch blocks, rather than modifying history. Add future immutable sequential tenant migrations and raise compatibility deliberately; do not edit applied SQL.

```sh
php scripts/tenant-operations.php tenants:migrate --agency=AGENCY_UUID
php scripts/tenant-operations.php tenants:migrate --all --limit=10 --after=TENANT_UUID
```

Start with a canary, verify it, then bounded batches and explicit continuation. Each migration command first requires a successful private tenant backup, drains writes under the central agency lock, enters maintenance, applies the reviewed tenant migration and updates central schema metadata. Failure marks only that tenant failed; other tenants are not rolled back. The current schema has one initial migration; future upgrade application/health/compatibility must be verified before adding versions. This is not a production fleet scheduler or zero-downtime schema rollout.

## Existing agency transfer

Use global application maintenance and drained workers. Back up central database, media, configuration and role/ACL metadata, restore them into an isolated operational rehearsal cluster and prove checksums before any live change. Preserve original central identities, memberships, roles and records. Provision a new empty dedicated database for each agency. `tenants:import-legacy AGENCY_UUID` accepts only a ready, never-imported tenant with its original seed fingerprint. It copies in dependency order, preserves UUIDs/revisions/numbers/timestamps and classified business audits, compares canonical per-table row hashes/counts and validates central actor/membership references. Source is read-only repeatable-read; destination copy is transactional.

The central registry and tenant commit are not distributed atomic. A crash after tenant copy commit but before central registry commit safely blocks a repeat because initial fingerprints differ; operator forward reconciliation must compare exact source/destination evidence before completing registry metadata. It must not erase/reimport changed tenant records. Cutover is allowed only after proof, while maintenance remains active. Revoke legacy business DML for the new ordinary central account. Original shared tables and records remain protected for acceptance/recovery, not deleted.

## Payments schema update — source and isolated rehearsal

The [Payments implementation](payments-module.md) adds immutable tenant migration `0002_payments.php` and eight explicitly tenant-owned financial tables. Version-one SQL stays unchanged. Schema-aware backups include new financial records and private payment proof/receipt paths after upgrade; old schema backups remain rehearseable. Runtime financial/business audit history is insert/read only, with separate receipt-sequence updates. Live Payments migration/activation is blocked until the required full private central backup and restoration rehearsal can be verified. Do not treat isolated PostgreSQL evidence as a live backup.
