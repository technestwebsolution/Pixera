# Pixera testing and code quality foundation

Branding is Pixera. Existing `storix_*` database/role names, `STORIX_PGSQL_TESTING`, private profiles and isolation guards are unchanged; see the [rename record and proposed migration plan](../development/project-renaming.md). Historical verification tables below retain their original dates and do not establish current PostgreSQL readiness.

## Scope

### Current CI status — Phase 0.7.3

[Pixera CI](../../.github/workflows/ci.yml) provides PHP 8.5/Ubuntu quality gates for pushes to and pull requests targeting the exact branches `richa`, `brijesh`, `feature`, `development`, `main` and `master`. It validates Composer metadata, installs existing locked dependencies with project scripts disabled, explicitly discovers packages under testing settings, runs the SQLite Pest suite, PHPStan level 5 and Pint check-only. See [quality-gates.md](../development/quality-gates.md#phase-073-github-actions-ci-foundation) for action pins, caching, permissions, commands and activation limits. The baseline tables below are historical observations.

CI uses no private environment file, database credentials, PostgreSQL service or migrations. A fresh application key is generated only for the job environment. All Laravel boots, including package discovery and Larastan, receive explicit in-memory SQLite and array cache/session/mail settings. PHPUnit's existing SQLite profile excludes `tests/Feature/Postgres`; pure guard and bootstrap-ordering regressions remain included. Ordinary pull-request events use read-only repository permissions and never receive project secrets.

**Deferred:** live PostgreSQL TLS/identity/role/ownership/membership/denied-connection verification, the PostgreSQL smoke test and migration testing remain pending unavailable or unverified private test credentials. Prior restricted-role connection verification did not succeed, so isolation must not be treated as passed. Keep the ignored private profile at `PGSQL_TEST_APPROVED=no`. No guard, database/role/service name or safety marker is changed by CI setup. Do not bypass a PostgreSQL guard or enable a refresh trait to make CI pass. SQLite success is not evidence of PostgreSQL migration compatibility.

Phase 0.7 establishes technical testing conventions without inventing business features. Original URS provenance is available in the Phase 0.4 study; reconciliation is complete but pending joint approval. Phase 0.5 standards are provisional documentation only, with business/deferred/phase gates preserved. Follow the [shared AI workflow](../development/ai-agent-workflow.md) and [accepted ADRs](../architecture/decisions/README.md). Future module and tenant tests must follow real implemented behavior and approved requirements.

## Verified baseline (2026-11-23)

| Item | Observed |
| --- | --- |
| Branch | `richa`; Phase 0.6 instructions were already uncommitted |
| PHP CLI | 8.5.13 |
| Laravel / Boost | 13.43.0 / 2.10.4 |
| Composer | 2.11.2 |
| Pest / PHPUnit | 5.3.7 / 13.4.7 |
| Pint | 1.32.3; no project Pint configuration found |
| Sanctum | 4.5.0 |
| PDO drivers | pgsql, sqlite, mysql |
| Existing tests | 2: one Unit example and one Feature root-response test |
| Baseline execution | 2 passed, 2 assertions |
| Pint check | Passed; no formatting violations reported |
| Static analysis | PHPStan and Larastan absent; phpstan/phpdoc-parser 2.4.1 is a parser dependency, not an analyzer |
| CI | No GitHub Actions workflows found |

The initial sandbox test attempt failed because PHP could not read `vendor/autoload.php`. An approved retry outside the sandbox passed with process settings explicitly pinned to the in-memory profile. No database refresh trait was enabled and neither existing test queries a database. These tests do not prove PostgreSQL compatibility, authentication completeness, or tenant isolation.

Phase 0.6 instructions cover accepted decisions, boundaries, repositories, tenancy, APIs, testing, documentation, Git, dependency approval, secret protection, missing requirements, completion reporting, and explicit requests before commits/pushes. No additional instruction rules were needed. Antigravity compatibility is supported by installed Boost source and official documentation; live loading in each developer's installation remains unverified.

## Fast test profile and safety gate

The existing `phpunit.xml` remains an in-memory SQLite profile. Its testing environment, SQLite connection, `:memory:` database, empty DB URL, array cache/session, and synchronous queue settings are now forced against inherited environment variables. This does not protect explicit alternate connection names or cached application configuration; inspect both before database-dependent tests.

Before running any suite:

1. Inspect tests, bootstrap/providers, and selected configuration for database calls, explicit connection overrides, external calls, and refresh traits.
2. Confirm no cached configuration is active: inspect `bootstrap/cache/config.php` and any `APP_CONFIG_CACHE` override. Do not print cached configuration, which can contain credentials. Resolve a cached configuration explicitly before running database tests.
3. Confirm the selected connection and target from effective settings without logging credentials. Do not assume `APP_ENV=testing` itself guarantees safety.
4. Use local fakes for storage and external services when tests exercise those boundaries. Synchronous queues execute jobs inline; they do not prevent side effects.
5. Only run refresh-enabled tests after verifying an isolated target and receiving explicit approval for destructive test operations. Never point tests at development or production.

The baseline had no cached configuration file, no relevant process override names, no database-using tests, and no application provider database work. No database connection was opened to inspect development credentials.

Run existing tests directly, avoiding `composer test`'s configuration-clear side effect:

```powershell
php vendor/bin/pest --compact
php vendor/bin/pest tests/Feature/ExampleTest.php --compact
```

When a shell or runner supplies conflicting variables, use a clean child process and verify the safety gate. Do not run commands that connect to a database merely to establish whether the test target is safe.

## Pest conventions

Retain existing working tests. The starter `true is true` unit test provides negligible product coverage, but is preserved. The root-response test already covers application boot and route wiring. No hypothetical business tests or redundant framework tests are required for this phase.

| Kind | Organization and expected evidence |
| --- | --- |
| Unit | `tests/Unit`; pure calculations and isolated logic without the Laravel application or database |
| Feature/API | `tests/Feature`, with `Api` subdirectories as needed; HTTP status, response contract, validation, persistence, side effects |
| Authorization | Feature/policy tests for allowed and denied actions; endpoint checks prove authorization is wired |
| Cross-tenant | Negative reads/writes, nested references, missing context, tenant switching, jobs, exports, caches and files as implemented |
| Repository | Feature integration tests using real Eloquent queries, constraints, filtering, stable pagination, and eager loading |
| Database/integration | Feature subdirectories initially, so existing Pest application binding and PHPUnit suite discovery apply; PostgreSQL group for engine-specific tests |
| Queue | Dispatch assertions with focused fakes plus separate handler tests for retries, idempotency, failure and tenant context |
| Storage | Fake the named disk; verify authorized access and denial, path isolation, and persisted effects without real cloud access |
| Regression | Put a defect reproduction beside the behavior it protects; retain it after the fix |

Use descriptive `test()` names consistent with current siblings, explicit arrange/act/assert separation, factories, and known expected outcomes. Avoid mocking query builders or reproducing production calculations in expected values. For future financial calculations, use integer minor units or decimal arithmetic and test boundary, rounding, and concurrency behavior against approved rules.

Do not globally enable `RefreshDatabase` in `tests/Pest.php`. Keep its commented starter declaration unchanged until isolation is verified. Prefer per-file `LazilyRefreshDatabase` when database coverage is needed, consistent with the installed testing skill; lazy refresh still performs destructive migrations and needs the same safety gate. Use `RefreshDatabase` explicitly where its behavior is required and justified. Neither trait is a database safety mechanism.

Use `php artisan make:test --pest NameTest --no-interaction` when adding tests, with `--unit` only for pure unit behavior. Re-run changed tests, then the relevant suite. Do not add a new top-level Integration suite without updating and checking application binding and test discovery.

## Dual database profiles (Phase 0.7.2)

The PostgreSQL PDO driver is available. SQLite remains the default in-memory profile. The new [phpunit.pgsql.xml](../../phpunit.pgsql.xml) is a version-controlled, credential-free integration profile; its private settings live in ignored `.env.testing.pgsql`. The earlier proposal to ignore the XML itself is superseded. [quality-gates.md](../development/quality-gates.md) records the installed static-analysis tools; the earlier Phase 0.7 baseline is historical.

The SQLite Feature suite excludes `tests/Feature/Postgres`. PostgreSQL's suite selects that directory only. Existing unit/feature tests and the Pest application binding are preserved. `RefreshDatabase` is not enabled globally or in the new PostgreSQL environment smoke test.

### Safety checks

[tests/bootstrap-pgsql.php](../../tests/bootstrap-pgsql.php) runs before Laravel or test discovery. It requires the private file, parses it independently of inherited process variables, and requires an explicit approval flag, loopback host, numeric port, approved database/user pair, nonempty password and explicit SSL mode. Unknown hosts, names, malformed ports, missing configuration and cached Laravel configuration fail closed.

Approved pairs are `storix_testing/storix_test_user`, `storix_testing_richa/storix_test_user_richa`, and `storix_testing_brijesh/storix_test_user_brijesh`. These allow-listed targets do not establish live provisioning or verified isolation. A future separately approved PostgreSQL CI job may use the default pair on a disposable isolated loopback service; the current workflow uses SQLite only. Other CI or remote endpoints require a reviewed safety change.

Before booting Laravel, the preflight uses a direct PDO connection for a read-only SELECT of actual database/session identity, role flags, ownership, memberships and CONNECT privileges. It rejects elevated roles, any direct role membership, a role that does not own the target database, CONNECT privilege on any other connectable database, or ownership of any other database. The ownership subquery deliberately has no datallowconn or CONNECT filter, so owning an inaccessible database also fails. Missing ownership-check results fail closed. It then overwrites database environment settings, empties DB_URL, clears inherited libpq options/service settings and selects array cache/session/mail and synchronous queues. The fixed application key is a public test fixture and must never be used outside tests.

[Tests\\TestCase](../../tests/TestCase.php) installs a test-only guard immediately after Laravel's LoadConfiguration bootstrapper and before RegisterProviders/BootProviders. It checks the effective default connection and target, removes alternate connection configurations, and binds [GuardedPostgresConnector](../../tests/Support/GuardedPostgresConnector.php). This connector revalidates configuration before creating PDO and verifies server identity before returning a connection to a caller. The shared TestCase also rechecks effective configuration and server identity after kernel bootstrap, before database-refresh traits run.

URL overrides, alternate read/write hosts, PDO options and non-public search paths are rejected. The presence of connect_via_database, connect_via_port or server_options is rejected even with null/empty values or values that appear to match the approved target. This prevents Laravel's DSN overrides or session options from bypassing the target checks, including later connector resolution during provider registration/boot. Cached-config and cached-route testing traits are explicitly rejected in this profile. No refresh or migration is performed by the guard.

These safeguards apply to the dedicated profile and shared TestCase, not arbitrary standalone Artisan commands. Composer autoload files, bootstrap/app.php, environment loading and configuration PHP run before the effective-configuration hook; they must remain free of database side effects. Raw PDO, custom drivers/test cases, deliberate replacement of the guarded connector, or mutation of an already-open connection can bypass harness protections. Provider code must still be reviewed. Use dedicated server-side role isolation as the final boundary; no PHP harness is a security sandbox. Do not use parallel testing, cached-config test traits or automatic worker database provisioning with this profile. Synchronous queues are not an external-side-effect sandbox; use focused storage/HTTP/job fakes when applicable.

### Manual provisioning — requires approval; no commands executed here

Use a fresh isolated local PostgreSQL instance containing no development or production data. Pin its major version to the deployment target once approved. Each developer should have a separate instance/port, or separate approved database/user pairs on an exclusively testing server. Do not share one refreshable database concurrently.

After explicit approval, an administrator can run these commands in `psql` on that isolated instance, using an administrator connection:

```sql
CREATE ROLE storix_test_user LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE
    NOINHERIT NOREPLICATION NOBYPASSRLS;
\password storix_test_user
CREATE DATABASE storix_testing OWNER storix_test_user TEMPLATE template0;
REVOKE ALL ON DATABASE storix_testing FROM PUBLIC;
GRANT CONNECT, CREATE, TEMPORARY ON DATABASE storix_testing TO storix_test_user;
```

Use `\password` interactively to avoid recording the password in SQL history or command arguments. Database creation is outside a transaction and is not performed by this task. The test role owns only its dedicated database and the objects it creates, allowing migrations/refresh inside that disposable boundary without cluster-level CREATE DATABASE or CREATE ROLE privileges.

PostgreSQL grants CONNECT/TEMPORARY to PUBLIC by default. Revoking CONNECT only from the test user does not override PUBLIC. On the **fresh exclusively testing instance only**, the administrator must remove PUBLIC/test-role access to every other connectable database, including `postgres` and `template1`. First review the generated statements:

```sql
SELECT format('REVOKE CONNECT ON DATABASE %I FROM PUBLIC, storix_test_user;', datname)
FROM pg_database
WHERE datallowconn AND datname <> 'storix_testing';
```

After reviewing and approving this exact instance, execute those generated statements (or re-run the SELECT with `\gexec`). Do not apply these revocations on a shared development/production cluster: other applications may rely on PUBLIC CONNECT. Ensure there are no other direct grants or role memberships for the test user.

Then, as administrator in the target database:

```sql
\connect storix_testing
REVOKE ALL ON SCHEMA public FROM PUBLIC;
ALTER SCHEMA public OWNER TO storix_test_user;
GRANT USAGE, CREATE ON SCHEMA public TO storix_test_user;
```

If using per-developer names, replace database and role identifiers consistently throughout. Revoke each test role's access to the other developer's database as well. Keep cluster superuser/admin roles separate.

Before approving the private target, the administrator must also verify the role owns no other database, including databases with connections disabled:

```sql
SELECT datname, datallowconn
FROM pg_database
WHERE datdba = (SELECT oid FROM pg_roles WHERE rolname = 'storix_test_user')
  AND datname <> 'storix_testing';
```

Expected: zero rows. Revoking CONNECT from an owner does not remove its ability to restore privileges, so connection denial alone is insufficient.

Add ordered `pg_hba.conf` rules on the test instance so only the target pair can authenticate, with explicit deny rules for the test role against other databases. Example loopback rules for the default pair (IPv6 needs equivalent `::1/128` rules):

```text
host storix_testing storix_test_user 127.0.0.1/32 scram-sha-256
host all            storix_test_user 0.0.0.0/0   reject
host all            storix_test_user ::/0        reject
```

Place them before any broad allow rule, use TLS where required, retain an administrator access path and have the administrator validate/reload the configuration. With SSLMODE=require the server must support TLS. SSLMODE=disable is allowed only for this explicitly isolated local test instance. Never expose the test role to development/production servers through permissive trust rules.

Copy [.env.testing.pgsql.example](../../.env.testing.pgsql.example) to ignored `.env.testing.pgsql` manually, restrict its file ACL to the developer, set a fresh test-only password and explicit host/port/SSL mode, and set `PGSQL_TEST_APPROVED=yes` only after approval of that exact instance/database/role. Do not reuse development passwords or application keys. A future separately approved PostgreSQL CI job would need equivalent isolated test-only configuration rather than inherited generic DB_* variables. The current Phase 0.7.3 SQLite job neither generates nor reads this private file. The Phase 0.7.2 foundation did not create or read a private file for credentials.

### Execution

```powershell
# Default SQLite tests, including pure safety-guard tests
php artisan test --compact
php artisan test --compact tests/Unit/PostgresTestEnvironmentTest.php

# After provisioning/approval: read-only preflight + PostgreSQL environment test
php vendor/bin/pest --configuration=phpunit.pgsql.xml --compact
php vendor/bin/pest --configuration=phpunit.pgsql.xml tests/Feature/Postgres/PostgresEnvironmentTest.php --compact
```

Use direct Pest for PostgreSQL so its private bootstrap runs before Laravel boots; do not invoke that profile through a development-bootstrapped Artisan process. A missing/unsafe target must fail the command, not silently skip integration tests.

Future cross-tenant authorization tests belong under `tests/Feature/Postgres` when they depend on PostgreSQL persistence/constraints. Use real factories, allowed access, denied reads/writes/nested references, missing tenant context and multi-agency membership cases per ADR-004. Run one such file with `php vendor/bin/pest --configuration=phpunit.pgsql.xml tests/Feature/Postgres/ActualTest.php --compact` once it exists. Add a per-file refresh trait only after separate approval for destructive testing on the verified disposable database. No hypothetical business tests were created here.

SQLite is suitable for engine-independent fast tests. PostgreSQL tests are mandatory for PostgreSQL-specific SQL, types/operators, constraints, migrations, locks and concurrency. No successful SQLite run proves PostgreSQL compatibility.

### Verification limits

Unit tests exercise rejection of missing settings, unapproved targets, effective connection overrides, unsafe role identities, access to other databases and ownership of inaccessible databases. Connector regressions reject late overrides before PDO creation. SQLite feature tests execute Laravel's bootstrap ordering and prove unsafe configuration stops before providers register, while safe configuration has only the approved connection and guarded connector before that stage. These tests do not open a PostgreSQL connection.

The earlier PostgreSQL profile invocation without private configuration correctly failed before any connection. Actual server-side identity/privilege SELECT execution and the PostgreSQL smoke test remain unexecuted pending approved provisioning. Synthetic identity tests verify decision logic, not live PostgreSQL catalog behavior. No database was created, dropped, migrated, truncated, reset or refreshed.

Privilege guidance: [PostgreSQL privileges](https://www.postgresql.org/docs/current/ddl-priv.html), [role attributes](https://www.postgresql.org/docs/current/sql-createrole.html).

## Formatting

Pint uses its installed Laravel preset because no project configuration exists. The Phase 0.7 request explicitly authorized a check-only run despite the general generated guidance favoring formatter execution.

```powershell
# Non-mutating check, used for this audit
php vendor/bin/pint --test --format agent
# Standard formatter after PHP edits, required by AGENTS.md
php vendor/bin/pint --dirty --format agent
```

Do not reformat the whole project as routine preparation. The Phase 0.7 audit did not change PHP. Phase 0.7.2 adds test-only PHP infrastructure and formats those changed files with Pint.

## Static analysis

Larastan 3.13.2 and PHPStan 2.3.7 were installed as development dependencies in Phase 0.7.1C. Level 5 checks application, route, configuration and bootstrap source. See [quality-gates.md](../development/quality-gates.md) for executable commands, isolation settings and stricter-level progression. No baseline or broad error ignores are used.

## Security review and operational follow-up

| Area | Finding and action |
| --- | --- |
| Environment exclusions | Private `.env.*` variants remain ignored. Exceptions allow sanitized `.env.example` and `.env.testing.pgsql.example`. The credential-free PostgreSQL XML profile is version-controlled. |
| Tracked secrets by metadata | Only `.env.example` matched the inspected environment/key/credential filenames. The inspected Git history paths for plaintext environments and private key files had no hits. This limited filename/history check is not a full content or remote secret scan. |
| Example credentials | Key, database password and cloud secret fields are empty; mail password is a null placeholder. No secret values were printed. |
| Debug/key | App config defaults to production and debug false; the example environment is local-development guidance. Deployment must explicitly disable debug, inject a protected stable application key and credentials, and restrict log access. Do not regenerate deployed keys casually. Actual deployment values were not inspected. |
| Database | Credentials are environment-driven; do not use default/root-style credentials in deployment. Test credentials require the isolated role described above. |
| Sanctum | Starter `/api/user` uses `auth:sanctum`. Project configuration exists at `config/sanctum.php`, with token expiration set to null. User lacks `HasApiTokens`, and stateful SPA middleware is not enabled. Token issuance/SPA login are unfinished integration work, not validated authentication flows. Review token expiry, abilities, CSRF, and stateful domains when implementing the approved flow. |
| CORS | No project override; framework defaults allow origins/methods/headers broadly with credentials disabled. Review an explicit origin allow-list and credential settings before introducing a cross-origin authenticated frontend; do not disable CSRF to make it work. |
| Session | HTTP-only defaults true and SameSite lax; secure-cookie setting is environment-driven. Require secure cookies under deployment HTTPS and deliberate domain/SameSite settings for the selected frontend origin. |
| Mass assignment | User explicitly allows name/email/password, hides password/remember token, and hashes passwords. This does not provide validation or authorization; never fill tenant or privilege fields from arbitrary request data. |
| Storage/queues | Local disk uses private storage; a separate public disk exists. Do not place tenant-private media there. Use named storage fakes and job fakes in tests; configured sync execution is not a network isolation guarantee. |

Do not modify application authentication/session/CORS configuration as an incidental audit fix. Resolve actual frontend origins, token policy, and deployment settings in their implementation tasks. Preserve tenant and biometric privacy requirements in ADR-004/005.

## Definition of completion and remaining approvals

For every development change: verify scope and ADRs, add appropriate behavior coverage, run focused checks, inspect tracked/untracked changes, run `git diff --check`, and report outcomes and skipped checks. Follow the shared workflow for branch ownership and explicit authorization before commit/push.

Open Questions and approvals:

- Complete deferred live PostgreSQL verification once valid test credentials are available. Keep `PGSQL_TEST_APPROVED=no` until isolation passes; refresh-enabled testing and migrations still require separate explicit approval on the verified testing target.
- Larastan/PHPStan installation was approved and completed in Phase 0.7.1C; see the quality gates for current results.
- Confirm actual deployment debug, key, TLS/session, CORS, and Sanctum policies when the deployment/frontend scope is authorized.
- Verify live shared-rule loading in Richa's and Brijesh's Antigravity installations.
- The supplied Phase 0.7 attachment ends after the mass-assignment checklist. This document covers the supplied scope; no omitted CI implementation or business-feature requirements are inferred.

## Phase 0.5 testing standards

Status: **Provisional policy, pending approval**, added 2026-11-27. Historical results above retain their original dates. This section defines test-design responsibilities; [quality gates](../development/quality-gates.md#phase-05-quality-policy) own executable tooling and [Ready/Done](../development/definition-of-done.md) owns task checklists. No new application or PostgreSQL verification is claimed here.

### Suite and isolation rules

Default phpunit.xml retains forced SQLite :memory:, empty DB_URL, testing environment and array/sync substitutes. tests/Pest.php does not enable RefreshDatabase globally; its commented import/use is not approval to enable it. Pure unit tests need no app/DB; feature/API tests boot the app. Repository/constraint/operator/lock/concurrency behavior specific to PostgreSQL must run against independently verified isolated PostgreSQL, never development data.

The existing phpunit.pgsql.xml bootstrap/preflight, private ignored profile and STORIX_PGSQL_TESTING remain unchanged. PGSQL_TEST_APPROVED stays no. Do not enable a refresh trait, migrate/seed, create/drop/truncate/reset or remove guards to make a test pass. Approval of live identity/TLS/roles/permissions comes before approval=yes; destructive integration tests require separate operation authorization. No PG command is executed in Phase 0.5.

Future layout: tests/Unit/Modules/<Module>, tests/Feature/Modules/<Module>, and tests/Feature/Postgres/<Module> under existing suite roots. Follow sibling Pest test()/it() conventions; descriptive behavior names, datasets for shared cases and synthetic explicitly scoped factories. New tests use Artisan/Pest generators per AGENTS when implementation is authorized. No per-module test runner or global database-refresh convention.

### Required observable coverage by change

| Change / boundary | Expected evidence when implemented |
| --- | --- |
| Pure rules / DTOs / calculations | Focused unit tests of approved valid/invalid bounds, exact arithmetic/rounding, transitions and invariant failures; no guessed Q values |
| Action / Service | Meaningful workflow outcomes, state/policy errors, atomic local rollback and intended post-commit effects; no forwarding-layer tests |
| Repository | Real scoped queries, paging/filter/sort/projection fields, nested parent/subject constraints; PostgreSQL tests for driver behavior, FKs/uniques/locks and races |
| API contract / validation | Successful response and persisted effect, JSON envelope/field exposure/status/error/header behavior, invalid fields/unknown privileged keys, bounds and compatibility |
| Authorization | Policy capability/assignment matrix plus HTTP proof authorization is applied; missing/inactive/nonmember, unassigned and foreign tenant/parent cases |
| Registered/guest gallery | Global login without entitlement, contact-match/identity-link without grant, wrong subject in same gallery, guest/account cookie confusion, expired/revoked/reissued links, proof replay and no allowance/history transfer |
| Financial integrity | Approved exact formulas/currency and historical package/quote preservation, corrections, duplicate payment/idempotency, aggregate/concurrent mutation and report reconciliation |
| Media/storage | Unpublished/foreign assets, permission/watermark/download controls, invalid/oversized/checksum uploads, immutable bytes, stale capabilities, expiry without original deletion and private URL leakage |
| Jobs / caches / reports | Tenant/context reset between jobs, enqueue-versus-execution revocation, lifecycle generation, correct scoped keys/invalidation, report authorization at delivery and freshness |
| Provider integrations | Exact fake requests/DTO normalization, signed callback/account routing, duplicate/out-of-order/retry/timeout uncertainty and cost limits; no external calls by default |
| Privacy/face | Active consent, withdrawal, authorized-gallery-only matching, other-subject rejection, provider deletion/late artifacts, no-match not broadening access; real-data/benchmark gates remain |
| Regression / compatibility | A reproducible distinct defect is prevented; document original IDs, denied boundary and stable behavior rather than internal method-call mirroring |

Use real implementation for deterministic in-process behavior and DB queries. Framework facades have focused fakes for actual external/time/queue boundaries; do not mock query builders. Create needed factory records before faking model events. Block stray HTTP in provider tests; select exact endpoints and assert payload/context. Freeze time when testing expiry/reminders; clean it between tests. If a queue is faked, separately exercise the job handler and idempotent/lifecycle behavior; dispatch assertions do not prove execution correctness.

Concurrent races require genuine independent transactions/connections and approved synchronization, not sequential requests labeled concurrency. PostgreSQL tests must surface database-dependent failures; successful SQLite tests are not compatibility proof. Test policy/validation value matrices at their owning layer and enough API cases to prove wiring without copying every matrix unnecessarily. Do not delete existing tests to reduce counts.

No new browser/plugin/runner is selected. Frontend tests follow [frontend standards](../development/frontend-standards.md) after tooling approval; API tests alone do not certify UI accessibility/session behavior. No coverage percentage or performance target is invented. Maintain requirement AC/T traceability using actual evidence only.

## Agency administration regression coverage — 2026-12-03

[Administration implementation evidence](../development/agency-administration.md) records the new M01 feature suite and pure simulated-delivery suite. The feature suite opts into the existing UsesIsolatedIdentityDatabase guard before RefreshDatabase; no global refresh was enabled. Both XML profiles force PIXERA_ADMINISTRATION_ENABLED and PIXERA_LOCAL_ONBOARDING_ENABLED off in server and environment namespaces, preserving isolation from locally activated runtime flags.

Coverage includes private logo validation/replacement/cleanup and tenant paths, current permissions/delegation, last-administrator rollback and legitimate transfer, pending-account login rejection, no implicit existing-user linking, scoped membership edits, invitation expiry/rotation/revocation, safe resources, stale-tab context guards, rollback on audit/simulation failure and SQLite constraint negatives. Simulation remains no proof; acceptance/activation tests are gated by an approved proof flow. PostgreSQL contention, concurrent acceptance and actual constraint-violation tests remain unexecuted until isolated target approval; SQLite passing is not evidence of PostgreSQL concurrency compatibility.

## Employee onboarding and recovery coverage — 2026-12-03

The lifecycle feature suites use the existing opt-in SQLite refresh guard. Native password broker, purpose/identity/agency-bound grants, one-use signed verification, replay/resend/revocation, rollback, pending login denial, session/remember-token invalidation, tenant role constraints, global audit isolation, SMTP policy/TLS/origin checks, sanitized delivery failures and encrypted SQLite queue payloads have synthetic coverage. Frontend tests use the existing native Node runner and actual Vue composable/API boundaries.

Both profiles force lifecycle/proof/SMTP flags off in server/env namespaces; explicit test configuration plus Mail/Queue fakes permits isolated source verification only. No simulated receipt is proof. No SMTP endpoint, PostgreSQL cluster, real user account or production session is used by these tests. [Implementation/gates](../development/identity-runtime-activation.md#employee-onboarding-and-recovery-source-milestone--2026-12-03) distinguishes passing source tests from unexecuted PostgreSQL concurrency, external delivery and owner-deferred browser acceptance.

## Platform administration source tests — 2026-12-03

[Platform coverage and results](../development/platform-administration.md#verification-and-remaining-gates) adds sealed bootstrap/rollback, explicit proof policy, platform sessions/capabilities, separate agency context, scoped mutations, stale authority/agency rejection, pending/last-admin invariants, audit/settings and frontend request-generation tests. All writes execute only in isolated SQLite fixtures. Guarded PostgreSQL source is prepared but unexecuted; full concurrency and live proof/SMTP/browser acceptance are separate gates. Private profiles and PGSQL_TEST_APPROVED=no remain unchanged.

## Authentication verification and runner location (2026-12-04)

The focused [checkpoint](../development/identity-runtime-activation.md#authentication-verification-checkpoint-2026-12-04) resolves the reported bootstrap blocker for the actual checkout without altering phpunit.xml or reinstalling dependencies. The historical failing invocation was unavailable, so its cause is not asserted. The old desktop Storix root is absent; explicitly use the Pixera repository and verify its branch.

After applying the existing [test-process isolation procedure](../development/quality-gates.md#executable-checks-and-isolation), the verified relative command is:

~~~powershell
Set-Location -LiteralPath 'D:\Technest web solution\Pixera'
php vendor/bin/pest --configuration=phpunit.xml --compact
~~~

An absolute configuration/test path also executed successfully:

~~~powershell
php 'D:\Technest web solution\Pixera\vendor\bin\pest' --configuration='D:\Technest web solution\Pixera\phpunit.xml' 'D:\Technest web solution\Pixera\tests\Unit\ExampleTest.php' --compact
~~~

These commands assume process-only testing settings, uncached configuration, SQLite :memory:, empty database URL and array session/cache/mail substitutes. They are not instructions to edit private environments, use the Composer setup/test scripts, clear shared caches, or connect to PostgreSQL.

New security regressions cover role reactivation delegation, login-eligible administrator continuity, case-insensitive but unambiguous global identity lookup, immutable legacy email/recipient attribution, and mandatory platform membership-read auditing with failure denial. The full suite passes 458 tests / 1,540 assertions. SQLite cannot certify PostgreSQL collation, expression-index uniqueness, locking or concurrency. Its guarded profile and PGSQL_TEST_APPROVED=no remain unchanged.
