# Pixera project rename

## Approved branding change — 2026-11-24

Pixera replaces Storix as the official product and repository name. The official Git remote is `https://github.com/technestwebsolution/Pixera.git`. Continue development on `richa`; no repository recreation or history rewrite is required. The five [accepted ADRs](../architecture/decisions/README.md) retain their decisions, acceptance dates and status; edits to those records only replace the product name.

Source branding now uses Pixera in project instructions, documentation, application-name defaults, sanitized templates, Composer/npm project metadata and future source-export names. Dependencies and business requirements are unchanged. The original URS remains untouched and unavailable; deferred phases are not completed by this rename.

## Files changed by this task

21 existing files were updated; this rename record is the only new source/documentation file. Files already untracked before the task remain untracked.

- Project entry points: `README.md`, `AGENTS.md`, `CLAUDE.md`.
- Boost generation input: `.ai/guidelines/storix.md` (path retained).
- Sanitized templates: `.env.example`, `.env.testing.pgsql.example`.
- ADR branding: `docs/architecture/decisions/README.md`, `ADR-001-modular-monolith.md`, `ADR-002-domain-repository-pattern.md`, `ADR-004-shared-database-multi-tenancy.md`, `ADR-005-face-recognition-provider-benchmark.md`, all in the same decisions directory. ADR-003 contains no old product name and is unchanged.
- Workflow/testing documentation: `docs/development/ai-agent-workflow.md`, `docs/development/quality-gates.md`, `docs/testing/testing-strategy.md`.
- Project metadata: `composer.json`, `composer.lock`, `package.json`, `package-lock.json`.
- Display defaults: `config/app.php`, `resources/views/welcome.blade.php`.
- Export naming: `scripts/export-source.ps1`.
- New record: `docs/development/project-renaming.md`.

Local `.git/config` also has the updated origin URL; it is repository configuration rather than a tracked source file. Existing uncommitted changes outside this list are preserved.

## Intentionally retained legacy identifiers

| Identifier or location | Reason for retention |
| --- | --- |
| `storix_testing` / `storix_test_user` and their `_richa` / `_brijesh` variants | Exact database/role pairs enforced by the PostgreSQL guard and its regression fixtures; the default pair has been reported provisioned by the owner. This rename does not verify that live setup. |
| `storix_test_admin` | Existing testing-cluster administrator; credentials remain private. |
| `postgresql-storix-testing-5433` | Existing dedicated Windows testing service. |
| `C:\Users\Admin\StorixTesting\pg17-5433` and its `data` directory | Existing isolated cluster storage, certificate and service paths. No directory or service is renamed. |
| `D:\Technest web solution\Storix` | Existing project checkout path; all tools continue using this directory. |
| `STORIX_PGSQL_TESTING` | Internal safety marker shared by the PostgreSQL bootstrap and TestCase. Renaming one side could disable the guarded application path. |
| `storix` and `5432;dbname=storix` in negative test fixtures | Deliberately unsafe database targets used to prove fail-closed validation. |
| `.ai/guidelines/storix.md` | Existing Boost custom-guideline path, retained to preserve links and regeneration discovery. Its contents now identify Pixera. |
| Private environment files and ignored local setup helpers | Excluded from this task. Existing database names, paths, credentials and local settings are not rewritten. |
| Existing `storix.zip` and `storix-source.zip` | Historical local archives are retained unchanged. An old archive is not an up-to-date or newly verified source export; private contents must not be assumed safe to share. Future exports default to `pixera-source.zip` and `.pixera-export-*` temporary files. |

Database names in [testing instructions](../testing/testing-strategy.md) and [.env.testing.pgsql.example](../../.env.testing.pgsql.example) remain literal operational targets. Do not substitute Pixera into SQL, role allow-lists or private configuration merely to match the display name. Generated caches, dependencies, Git history and existing archives may retain historical strings and are not branding sources to rewrite.

## Application display name and private settings

The application configuration and welcome-page fallback use Pixera. `.env.example` sets `APP_NAME=Pixera`; frontend/mail template names inherit that value. Existing private environments override defaults and were not modified. Their owners must separately review any display-name update and cached configuration in a controlled deployment.

Changing `APP_NAME` may also affect framework-derived session-cookie, cache and Redis prefixes. Review those consequences, session continuity and cache invalidation before changing a running environment. This task does not clear caches, rotate keys or alter live namespaces.

## Proposed separate controlled migration — approval required

1. Inventory actual database names, owners, role memberships, database/schema grants (including PUBLIC), service configuration, ACLs, TLS files, local scripts, environment references and deployment secrets without exposing credentials. Review all consumers and agree exact new identifiers and a maintenance window. Do not infer production or development database names from test fixtures.
2. Approve a tested backup/restore and rollback procedure for each affected environment. Keep the existing isolated cluster and development instance separate; preserve historical data and access restrictions. The checkout and guideline paths can remain unchanged indefinitely.
3. Review a coordinated change to guard allow-lists, bootstrap markers, fixtures, service/data paths and private profiles. Never weaken fail-closed validation or temporarily permit a development database to make a rename pass.
4. Execute only the separately approved infrastructure/database operations during maintenance. Revalidate ownership, zero privileged role flags and memberships, PUBLIC-derived access, rejection of other databases, loopback binding, TLS and private-key ACLs. Database or service renaming is not authorized by this branding task.
5. Run the non-refreshing PostgreSQL smoke test first, followed by explicitly approved PostgreSQL integration tests. Review SQLite tests, PHPStan, Pint and configuration/export checks. Stop and roll back on an isolation or compatibility failure; migrations and database refresh need their own authorization.
6. Update operational documentation after successful verification. Retire old identifiers or backups only after approval and the agreed retention period; do not delete directories or archives as a shortcut.

## Rename verification — 2026-11-24

| Check | Result |
| --- | --- |
| GitHub repository access | `git ls-remote` returned HEAD and `refs/heads/richa` from the Pixera URL. |
| Local origin | Fetch and push URLs both use `https://github.com/technestwebsolution/Pixera.git`. |
| Pest, isolated SQLite profile | 49 tests passed, 63 assertions; PostgreSQL tests excluded. |
| PHPStan/Larastan level 5 | Passed, zero analysis errors. |
| Pint | Application configuration formatting and full check passed. |
| Composer validation | Passed; lockfile dependency payload unchanged. Only its content hash was refreshed for root project metadata. |
| Documentation links | 44 local links checked, none missing. |
| Source-export script | PowerShell syntax check passed; no new archive generated. |
| Whitespace | `git diff --check` passed. |

Existing test files, private environments and database safety configuration were verified unchanged from the beginning of this task. Historical dependency additions already in the working tree remain developer work from earlier phases, not installations made by this rename.

## Remaining approvals and limitations

- No operational identifier migration is approved or required for the Pixera branding change.
- Private display-name updates and any resulting cookie/cache namespace transition require an owner-controlled rollout.
- Live restricted-role isolation and the non-refreshing PostgreSQL smoke test were pending private credential setup before this rename. This task does not authorize editing that private profile or mark those checks as passed.
