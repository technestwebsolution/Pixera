# Tenant security and PostgreSQL test evidence

Run the dedicated runner only within the owner's scoped authorization:

```sh
php scripts/test-tenant-postgres.php
php vendor/bin/pest --compact
node --test tests/Frontend/*.test.js
npm run build
```

The architecture runner creates a fresh PostgreSQL cluster under a private temporary directory, random loopback port excluding 5432, fixed disposable central `storix_testing`, random bootstrap password, separate restricted identities and synthetic agencies. SCRAM is required. It never connects to the live Pixera server. The separate process-only approval and owner-only manifest bind host/port/database/role/ownership token. The connector rejects active ports, unknown databases, invalid roles, URLs and overrides before queries. Cluster shutdown runs in finally. Private diagnostics may retain synthetic credentials; do not publish that directory. Do not point tests at a restored real-data clone.

`phpunit.tenancy.xml` is separate from the unchanged legacy PostgreSQL guard. `PGSQL_TEST_APPROVED=no` remains; the ordinary suite forces SQLite and rollout flags off. SQLite alone is not tenancy acceptance.

Latest isolated checkpoint: 17 PostgreSQL tests/117 assertions passed. Covers A/B physical DBs and distinct credentials, wrong-password/cross-connect/DDL/TEMP denials, restricted central account and legacy DML denial, duplicate provisioning, real process concurrency for sequence/crew conflicts, migration failure isolation/retry, membership/status/schema/identity rejection, forged connection input, stale-generation writes, private document isolation, API metadata redaction, all implemented business modules, native PDF issuance/immutable accepted conversion, actual queued provisioning, legacy import preservation, independent backup/restore, rejection of new-write rollback, context cleanup and generation-aware cache isolation. Full suite and browser results must be recorded separately; isolated synthetic screenshots do not establish actual Herd acceptance.

Observed synthetic cold connection 5.31 ms; same-scope reuse 0.0088 ms; registration plus provisioning 182.25 ms; empty clients API 9.69 ms with 9 central/3 tenant queries, 7.01 ms SQL, 75 response bytes and 54.5 MiB peak PHP memory. Dashboard: 25.27 ms, 13 central/zero tenant queries; Event calendar: 27.03 ms, 13 central/3 tenant queries. A bounded worker drain of the suite’s accumulated provisioning jobs took 3,233 ms. These are one local sample, not an SLA or a claim of faster multi-database queries. Later evidence files supersede these samples explicitly. Measurements include authorization and are single local samples, not isolated hardware benchmarks.

Required negative tests for future modules: selected-tenant API IDs, central authorization/revocation, stale context/revisions, actual PostgreSQL credential restrictions, tenant job cleanup/generation, scoped files/cache and migration/restore preservation. Preserve all previous module tests. PHPStan remains deferred. Source-security/export scripts need PowerShell; report unavailable tooling instead of claiming checks passed.

Final ordinary suite bootstrap explicitly forces session/queue/cache connections to SQLite and removes all other connection aliases before providers register. A post-cutover run exposed inherited aliases; they were corrected, and a negative regression now rejects central/pgsql aliases before PDO connection. The failed attempt addressed a nonexistent `:memory:` PostgreSQL database and did not modify live data. The final passing suite includes these guards.

Final current-tree regression checkpoint: 654 ordinary Pest tests / 3,001 assertions; 177 frontend tests (including concurrent external homepage additions); 17 disposable PostgreSQL tests / 117 assertions. Actual authenticated synthetic A → B → A switching, A-only Client creation/refresh/isolation, and B Attendance check-in/out passed. The shared request-ID helper supports HTTP without randomUUID and retains the same ID across failed retries. Registration/progress UI, gated platform browser access and owner visual acceptance remain separate gates. See [consolidated evidence](database-per-tenant-verification.md).
