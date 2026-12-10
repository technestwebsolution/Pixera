# Tenant backup and recovery

See [provisioning identities](tenant-provisioning.md) and [migration procedure](tenant-database-migrations.md).

```sh
php scripts/tenant-operations.php tenants:backup AGENCY_UUID
php scripts/tenant-operations.php tenants:restore AGENCY_UUID BACKUP_UUID
php scripts/tenant-operations.php tenants:restore AGENCY_UUID BACKUP_UUID --activate --expected-generation=1
php scripts/tenant-operations.php tenants:audit-publish AGENCY_UUID
```

The backup command drains tenant writes, marks maintenance, verifies the database marker and captures custom pg_dump plus matching referenced media. Private UUID directories contain database/media SHA256, tenant identity, schema/generation, per-table canonical hashes/counts and file hashes. The selected database and paths come only from trusted metadata. No backup is web-addressable. Local filesystem protections are implemented; encrypted remote storage, retention, scheduled jobs, PITR and disaster recovery infrastructure are production work, not claimed here.

Restoration creates a NEW physical database/role/secret. It never overwrites or drops the active database. It verifies archives, schema, logical identity, all business rows (including money, snapshots, numbering and relationships), central references and restricted runtime permissions. Media is extracted into an isolated rehearsal directory and checksummed; changed or missing active media blocks automatic activation and requires an explicit media recovery review. Existing files are never overwritten automatically. This conservative local workflow is a tested rehearsal, not a complete lost-disk recovery product.

A private atomic operation journal is written before resource creation and records resource/secret reference/generation and reserved, fenced, activated/rehearsed or failed states. Failed resources remain for inspection, never silently adopted/deleted. An activated recovery fences old runtime writes/CONNECT, atomically changes registry mapping and increments generation. Old database stays recoverable. Stale jobs, browser saves and cache keys no longer match. Agency B mapping/data is untouched when A restores.

Automatic activation additionally requires current business fingerprints equal the backup and the expected generation still current. It refuses to roll back over new writes. After new writes use forward repair or a separately designed, verified reverse synchronization. If old credentials are fenced but registry switch fails, the tenant is marked failed and the journal identifies recovery resources; resolve under maintenance rather than reopening writes. Before cutover, restore original configuration/ACL/HBA only after verifying original target; after cutover with no writes, verified mapping recovery may be used; after writes, never blindly set the legacy flag off.

Central identity/registry/session/queue state is backed up separately. Full restoration needs the central backup, tenant archive, media manifests, private encrypted secret vault and unchanged APP_KEY, plus reviewed role reconstruction/ACL commands. Privileged recovery credentials remain offline/private. Never expose database passwords, dumps or environment files through reports. Independently restoring a tenant does not roll back global passwords, memberships or platform authority.

## Payments schema update — source and isolated rehearsal

The [Payments implementation](payments-module.md) adds immutable tenant migration `0002_payments.php` and eight explicitly tenant-owned financial tables. Version-one SQL stays unchanged. Schema-aware backups include new financial records and private payment proof/receipt paths after upgrade; old schema backups remain rehearseable. Runtime financial/business audit history is insert/read only, with separate receipt-sequence updates. Live Payments migration/activation is blocked until the required full private central backup and restoration rehearsal can be verified. Do not treat isolated PostgreSQL evidence as a live backup.
