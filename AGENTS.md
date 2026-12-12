<laravel-boost-guidelines>
=== .ai/storix rules ===

# Pixera project instructions

Use Pixera as the official name. This guideline's legacy filename is retained deliberately; see [the rename record](docs/development/project-renaming.md). Do not rename infrastructure or safety identifiers during branding work.

Read and follow [the shared AI development workflow](docs/development/ai-agent-workflow.md) before every task. Paths here are relative to the repository root. This maintained Boost generation input references the shared project rules rather than duplicating them.

Follow the five [accepted ADRs](docs/architecture/decisions/README.md), [source study](docs/requirements/urs-analysis.md), [controlled addendum](docs/requirements/urs-addendum-v1.0.md), [decision register](docs/requirements/decision-register.md) and [provisional Phase 0.5 standards](docs/development/coding-standards.md). Phase 0.4 reconciliation is complete, pending joint approval; Richa selected 11 directions and ten decisions remain deferred. Do not invent requirements, populate the empty URS placeholder, silently override ADR-004 for registered clients or approve unresolved details. Provisional documentation does not authorize Phase 0.8 or Phase 1.

Verify actual runtime and package versions rather than treating generated summaries as deployment policy. Do not reinstall Boost or install dependencies, skills, or MCP servers without approval. Preserve useful integrations and installed skills.

Follow the owner-approved [Pixera global design standard](docs/development/frontend-standards.md#pixera-global-design-standard): black, white and neutral grey, centralized theme tokens and reusable components across all existing and future frontend modules. Decorative colored accents require explicit owner approval.

Apply the owner-approved [full-stack delivery, design, maintainability and performance rules](docs/development/frontend-standards.md#owner-approved-delivery-and-performance-standards): actual API-backed frontend/backend delivery together; design references or explicit design approval; shared monochrome components/tokens; focused readable functions; no oversized pages/controllers, duplicated work or fabricated facts; measured performance and joint backend/frontend verification. Preserve approved existing screens and fresh tenant authorization. This maintained generation input references the single detailed standard rather than duplicating it.

For Settings, follow [the shared source/activation record](docs/development/settings-module.md): tenant-scoped configuration, personal preference separation, captured agency/revision checks, permission-aware presentation, lazy active-tab loading and honest unavailable states. Wait for owner design references before visual implementation; preserve approved screens.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== herd rules ===

# Laravel Herd

- The application is served by Laravel Herd at `https?://[kebab-case-project-dir].test`. Use the `get-absolute-url` tool to generate valid URLs. Never run commands to serve the site. It is always available.
- Use the `herd` CLI to manage services, PHP versions, and sites (e.g. `herd sites`, `herd services:start <service>`, `herd php:list`). Run `herd list` to discover all available commands.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

<!-- pixera-project-instructions:start -->
## Pixera project instructions

Pixera is the official project name. Preserve legacy infrastructure and testing identifiers as documented in [the rename record](docs/development/project-renaming.md).

Before every task, read and follow [the shared AI development workflow](docs/development/ai-agent-workflow.md). It defines the architecture, module boundaries, repository pattern, tenant isolation, API, security, testing, documentation, Git, dependency approval, and completion rules shared by Codex and Antigravity.

The five [accepted ADRs](docs/architecture/decisions/README.md) govern architecture. Original URS provenance is in [the study](docs/requirements/urs-analysis.md); the [controlled addendum](docs/requirements/urs-addendum-v1.0.md) and [decision register](docs/requirements/decision-register.md) record 11 Richa-selected directions, ten deferred decisions and pending joint approval. The repository URS.md is still an empty placeholder. Phase 0.4 reconciliation is complete; [Phase 0.5 standards](docs/development/coding-standards.md) are provisional documentation, not implementation authorization. Preserve original wording/ADRs and all decision gates, including Q-05/ADR-004 and authorized-link clarification. Do not begin Phase 0.8 or Phase 1 without explicit authorization.

Verified on 2026-11-27: local CLI PHP 8.5.13, installed Laravel 13.43.0, Boost 2.10.4. The generated PHP 8.4 statement above is stale, not a verified deployment requirement. Check current runtime, Composer constraints, and installed versions before relying on APIs.

Preserve the generated Boost block. Maintain the regeneration reference in [.ai/guidelines/storix.md](.ai/guidelines/storix.md); after authorized regeneration verify that the shared workflow reference survives. Do not reinstall Boost to refresh instructions.
Follow the owner-approved [Pixera global design standard](docs/development/frontend-standards.md#pixera-global-design-standard): black, white and neutral grey, centralized theme tokens and reusable components across all existing and future frontend modules. Decorative colored accents require explicit owner approval.


### Owner-approved full-stack design and performance rules

For every user-facing task, follow [the permanent delivery/performance standard](docs/development/frontend-standards.md#owner-approved-delivery-and-performance-standards): develop real backend and frontend together, obtain screenshots or explicit design approval, preserve approved screens, reuse shared Vue components and monochrome tokens, keep functions/controllers/pages focused, avoid redundant database/API work, measure performance, display no fabricated facts and test both sides. Review function size as a maintainability guide, not a rigid line limit. Never trade fresh authorization or tenant isolation for caching/performance.

### Permanent Vue component and acceptance requirements

Use Vue SFCs and the Composition API for reusable UI. Extend the canonical shared library in `resources/js/components/ui` and the centralized monochrome tokens in `resources/css/app.css`. Keep buttons, fields, tables, cards and dialogs consistent. Keep feature APIs and business logic in focused services and composables and use native semantic HTML inside components. Preserve the approved sidebar and authentication designs.

Obtain screenshots or approved written layouts before designing pages and create an original Pixera interface. Deliver functional Laravel APIs and mounted Vue routes together, verify permissions, validation and page states, and measure relevant query and frontend loading costs. API tests alone cannot establish module completion. Obtain the owner's visual acceptance of mounted browser pages before proceeding to the next module. Follow the [component architecture and acceptance standard](docs/development/frontend-standards.md#vue-component-architecture-and-acceptance).

Every implemented module must have a regression test proving its intended global sidebar destination opens its mounted browser page, including direct access, refresh, active navigation and disabled-runtime behavior. Crew must open `/crew`; employee administration belongs to Settings → People and `/employees`.

Follow the [permanent Pixera Vue UI system](docs/development/frontend-standards.md#permanent-vue-ui-system) and its [component API and page coverage guide](docs/development/ui-design-system.md) for every user-facing page. Keep colors, typography, spacing and responsive breakpoints centralized in `resources/css/app.css`; use canonical components in `resources/js/components/ui` for recurring buttons, fields, cards, tables, navigation, dialogs and feedback. Every route must work at desktop, tablet and mobile sizes. Preserve approved layouts, obtain design references before designing new business pages, verify actual mounted browser pages before claiming completion, and keep feature backend/API implementation paired with the UI. Keep functions and pages focused; avoid duplicated requests, logic, dependencies and styling. Complete each module as one coherent implementation and report exact automated and browser evidence plus remaining gates.

<!-- pixera-project-instructions:end -->

### Settings configuration delivery

Follow [the Settings source and activation record](docs/development/settings-module.md). Reuse existing employee, role, logo and audit APIs; keep personal preferences separate from agency configuration. Keep standalone Settings API activation gated pending operational authorization. Preserve the approved vertical Settings navigation and verify supported forms through mounted pages.

### Database-per-tenant architecture — owner approved 2026-12-08

[ADR-006](docs/architecture/decisions/ADR-006-database-per-tenant.md) supersedes ADR-004 only for database placement. Follow [the implementation architecture](docs/development/database-per-tenant-architecture.md) and [table ownership](docs/development/tenant-table-ownership.md). Central persistence is authoritative for identity/platform; agency business persistence must use explicit trusted tenant connections with fresh central authorization, never implicit shared business fallback. Use tenant-specific immutable migrations, tenant-aware jobs/cache/private storage and actual PostgreSQL cross-tenant tests. Keep the default central. Preserve reusable Vue UI and paired backend/frontend delivery, scoped activation approval, automated plus actual browser verification, and one consolidated report. Do not delete historical shared tables. Future modules must not reintroduce shared business persistence. Keep the legacy PGSQL_TEST_APPROVED guard at no; only the separately authorized disposable-cluster runner enables its own process-scoped testing approval.
