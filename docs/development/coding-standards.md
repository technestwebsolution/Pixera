# Pixera coding and development standards

Status: **PHASE 0.5 — PROVISIONAL STANDARDS COMPLETE, PENDING APPROVAL**. Prepared 2026-11-27. These are proposed engineering conventions, not permission to implement a business requirement or approve a design.

## Prerequisites and authority

Phase 0.4 reconciliation is complete, **pending joint approval**: 11 directions selected by Richa, ten decisions DEFERRED — NOT APPROVED. The [original study](../requirements/urs-analysis.md), [controlled addendum](../requirements/urs-addendum-v1.0.md), [decision register](../requirements/decision-register.md) and [accepted ADRs](../architecture/decisions/README.md) govern scope. All 100 functional and 12 NFR requirements remain full acceptance scope. The repository URS.md is an empty placeholder, not the original. Original source and exact wording stay unchanged.

The current task authorizes provisional standards documentation despite pending joint approval. It does not authorize Phase 0.8, Phase 1, business code, migrations, dependency changes or provider setup. No joint signoff, target, deployment policy or feature completion is inferred.

Canonical sources, each maintained once:

| Subject | Authoritative location for its detail |
| --- | --- |
| PHP style, API coding, database coding and security implementation conventions | This document; architecture contracts remain in the linked Phase 0.4 designs |
| Module placement, layers, registration and lifecycle | [Module development guide](module-development-guide.md) |
| Persistence contracts, Eloquent, DI and transaction boundaries | [Repository pattern guide](repository-pattern-guide.md) |
| Vue organization and client behavior | [Frontend standards](frontend-standards.md) |
| Branches, PRs, reviews and conflict coordination | [Collaboration workflow](collaboration-workflow.md) |
| Task readiness, completion and reusable module checklist | [Definition of Ready and Done](definition-of-done.md) |
| Test design and database isolation | [Testing strategy](../testing/testing-strategy.md#phase-05-testing-standards) |
| Executable tools, isolation and historical verification | [Quality gates](quality-gates.md#phase-05-quality-policy) |
| Agent operating sequence and instruction regeneration | [Shared AI workflow](ai-agent-workflow.md) |

Accepted ADRs are binding architectural direction. Richa-selected directions are evidenced selections with pending joint/detail approval. Phase 0.4 database/API schemas are conditional designs. All new conventions here are Proposed until reviewed. Where sources differ, record the conflict; do not silently turn a style guide into a requirement/ADR override.

## Verified installed baseline

Read-only inspection on 2026-11-27: PHP CLI 8.5.13; Laravel 13.43.0; Sanctum 4.5.0; Boost 2.10.4; Pest 5.3.7; Larastan 3.13.2; PHPStan 2.3.7; Pint 1.32.3. Composer declares PHP ^8.3 and Laravel ^13.17; constraints are not the deployment runtime or exact installed version. No constraints were changed. Vue, a Vue router/store, frontend test runner and TypeScript are not installed in the current package manifest. Existing Vite tooling is not proof of an implemented Vue application.

Use the installed major APIs. Boost search-docs is preferred when available; otherwise inspect installed source or official versioned documentation. No Boost documentation tool is exposed in this session; provider registration, bindings and paginator syntax were checked against installed Laravel source. No framework source is modified.

## PHP 8.5 typing, style and naming

- Use PSR-12 as a readability baseline and the installed Pint Laravel preset as formatting authority; do not introduce a new formatter configuration/preset. New handwritten application class files should use `declare(strict_types=1);` after the opening tag. This is a proposed convention for authorized future code, not a retrofit across generated files or a change to deployment PHP requirements.
- Strict types control scalar calls from the declaring file; they do not validate HTTP strings, authorize a caller or make JSON/ORM attributes trustworthy. Validate/convert at boundaries, preserve framework override signatures and avoid coercive casts that hide invalid identifiers/money.
- Use explicit parameter/property/return types, including void; nullable/union types only where meaningful. Use PHPDoc for collection generics, array shapes and non-obvious invariants; do not repeat native types. Avoid mixed unless an actual external boundary requires it.
- Classes/interfaces/enums/DTOs use StudlyCase; methods/variables camelCase; tables/columns/config keys snake_case. Enum cases use TitleCase per AGENTS.md. Namespaces mirror paths: `App\Modules\ExampleModule\Actions\RenameRecord`. Methods communicate intent, such as findAccessibleGallery, not generic process/manage.
- Prefer constructor injection and property promotion for required dependencies. Use readonly DTO/value-object properties when immutable; keep Eloquent models compatible with framework lifecycle. No empty zero-argument constructor unless needed for controlled construction.
- Enums represent approved finite states only. Q-06/Q-09 state names are not approved because a diagram illustrates them. DTOs carry explicit validated inputs/outputs; small value objects earn their place by enforcing real invariants. Money representation/currency/rounding remains Q-07; do not implement a Money value object that settles those choices.
- Use braces for all control structures, descriptive predicates, early exits where clearer, small cohesive methods and explicit imports. Avoid magic service location, global state and hidden query work in accessors/serialization.
- Write PHPDoc for why a constraint exists; ordinary comments explain unusual behavior, not the obvious operation. Remove obsolete TODOs only within approved scope; link unresolved decisions rather than coding guessed defaults.
- Apply SOLID to real boundaries, DRY to stable duplicated knowledge, KISS to implementation and YAGNI to speculative abstractions. No universal BaseRepository/BaseService, automatic module loader, command bus or package merely to satisfy a diagram.

## Errors, configuration and logging

Use domain exceptions for expected named outcomes and map them at the API boundary; do not catch Throwable and return success/empty lists. Unexpected errors are reported once with safe correlation and sanitized JSON. Validation, authorization, missing foreign resources, stale versions and transient provider failures remain distinguishable. Do not leak SQL, stack traces, credentials or another tenant's existence.

Read environment variables only through configuration files; application code uses config(). Keep safe defaults, bounded timeouts and deployment-specific secrets outside Git. Runtime secrets and APP_KEY are not regenerated for convenience. Necessary configuration edits within an already authorized implementation are covered by that scope; do not request duplicate permission. Operational cache clearing still requires applicable target/scope authorization and isolation. This documentation task authorizes neither. Never run composer setup as task preparation; it can install packages, generate keys and migrate.

Structured logs carry event name, agency/subject scope where appropriate, actor, resource ID, correlation, outcome and safe error code. Never raw passwords, CSRF/link tokens, signed URLs, credential headers, private photos/selfies, embeddings or unnecessary contact data. Audit events have a reviewed catalogue and access/integrity/retention rules under Q-20; logging is not a substitute for financial or consent history.

## API coding conventions

Follow [API contracts](../architecture/api-standards.md); do not duplicate or rename its 125 proposed operations through this guide. Product routes use /api/v1, plural resource paths and resource-oriented controllers; proposed dotted names such as api.v1.example_records.index must be unique. The existing starter /api/user route is not rewritten here. Register the version prefix once; no double /api or /v1.

Use Form Requests for substantive authorized business commands. Controllers select intended validated fields, create explicit input DTOs, call an owner Action/query contract and return an API Resource. A small genuinely trivial transport validation need not get a forwarding layer. Business workflows/queries do not live in controllers. Request validation does not replace policy checks or DB constraints.

Resources allow-list fields and scoped relationships; no raw model-to-JSON dumps or provider payloads. Preserve the proposed data/meta.request_id envelope and list metadata/links. Errors use error.code/message/fields plus meta.request_id. A 204 response has no body. The architecture document owns exact contracts; examples are not a new approved envelope.

| HTTP outcome | Convention, subject to documented endpoint contract |
| --- | --- |
| 200 / 201 / 202 / 204 | Read/update; created; queued with status resource/Location; completed no-content |
| 400 / 401 / 403 / 404 | Malformed context; unauthenticated; denied capability; absent/foreign resource without enumeration |
| 409 / 410 / 413 / 415 / 422 / 429 | State/version/idempotency conflict; validated expired access; too large; unsupported media; invalid fields; throttled |
| 500 / 503 | Sanitized unexpected failure; temporarily unavailable dependency |

Validate positive bounded page sizes, allow-listed filters/sorts/search fields and deterministic ID tie-breaks. Architecture defaults (25/max 100, rate numbers) are candidate values, not approved quotas. Bind values, map identifiers and explicitly define literal-versus-wildcard search; never interpolate client SQL. Bound date ranges/relationship expansion and prevent N+1 through selected eager loads/Resources.

Authentication establishes identity; policy/context establishes scope. Member A, guest G and registered client R are distinct; C selects exactly G or R, never a union. Cookie mutations require CSRF; verified provider callbacks need their own authenticity check. No blanket CSRF disable or token storage in localStorage. Preserve reviewed session rotation, logout and secure cookie behavior; exact Q-05 proof/linking rules remain pending.

Idempotency keys bind actor, agency/authorization, operation/resource and normalized payload; reauthorize replays. Same key/different payload conflicts. Retention and uncertain external effects need Q-07/Q-14 approval, not an invented 24-hour default. Rate-limit login/link proof/public intake/upload/search/report work with correct actor/tenant/grant/IP dimensions and approved budgets. Proxy headers require trusted-proxy configuration, not blind trust.

Document method/path/auth/context/permissions/request/resource/errors/paging/filter/sort/idempotency/rate/lifecycle and original IDs before implementing an endpoint. Add contract success and denial tests. Breaking fields/auth/enum changes require reviewed compatibility/version/deprecation plans; the same Actions serve web and future approved clients. No current mobile-app scope is inferred.

## Database and migration coding

Follow [database design](../architecture/database-design.md) and [tenant design](../architecture/multi-tenancy.md). Business UUID keys remain Proposed Q-21; existing users.id bigint remains compatible. Q-07 monetary types, scales, currency/rounding/formulas are deferred. Examples are not approved DDL.

- Plural snake_case tables, snake_case columns and singular parent_id foreign keys; descriptive joins such as membership_roles may use their explicit approved domain name. Every tenant table has non-null agency_id unless a deliberate reviewed exception applies.
- Parent references must match tenant and relevant event/gallery/subject/user tuple. Referenced composite FKs need matching unique keys; optional references keep mandatory tenant keys and enforce approved all-or-none optional parts. A global user reference proves identity, not membership or resource authority.
- Name constraints/indexes descriptively, e.g. example_records_agency_id_id_unique. PostgreSQL identifier-length limits require short stable names for long composites. Child FK indexes are deliberate, not assumed automatic. Inspect existing indexes to avoid redundant prefixes; measure representative plans after approved isolation.
- Future migrations use Artisan timestamped verbs, one documented owner and coordinated identifiers. Keep discovery central in database/migrations; do not introduce parallel discovery paths. Shared/deployed migrations are immutable; amend through new reviewed migrations.
- Use expand/backfill/validate/contract for populated data; bounded restartable backfills, lock/availability budgets and deployment ordering need review. down() is honest about destructive/irreversible data loss; prefer approved forward fixes. No rollback promise from merely recreating an empty table. Database operations require explicit safe-target authorization.
- Actions own short transactions, versions, row locks and unique/check/FK constraints. Mutable preflight validation alone cannot prevent races. Lock shared staff/calendar or subject/selection invariants in stable order; event-row locks alone do not prevent concurrent overlap on different events.
- Use exact integer-minor-unit or fixed decimal arithmetic only after Q-07 selects its details; never binary floating point. Preserve quotation snapshots, source currency and adjustment/audit history. No gateway/card-secret storage, automatic currency conversion or accounting formula is invented.
- Store instants as PostgreSQL-compatible UTC timestamptz; preserve approved IANA zones for event/reminder local-time meaning. Calendar/date-only facts are not silently converted into instants. Test DST and rescheduling after Q-06/Q-14 decisions.
- Soft deletes are selective lifecycle tools, not universal retention or authorization. Financial, consent and audit history cannot be silently cascaded/overwritten. Gallery expiry denies access without deleting originals. Q-12/Q-20 retention/legal/backup/deletion values remain pending.
- Factories and seeders use synthetic, explicitly tenant-bound relationships and safe states; never real credentials/biometrics. Future module factories remain in database/factories/<Module> for existing PSR-4 discovery and use explicit factory association if module model discovery needs it. Seeders are never run on a shared DB without authorization.

## Tenant security and provider rules

Member requests resolve agency from valid membership plus capability/assignment; caller agency IDs do not authorize. Missing/ambiguous required scope fails closed before queries/side effects. Scope repositories, joins, aggregates, validation, eager loading, reports and route binding; composite constraints and policies provide independent defenses.

Richa's CUSTOM Q-05 supports global client identity and both G/R resource paths. Tenant CRM records, audited identity links and explicit resource grants remain separate. Contact equality, registration or a link record never auto-authorizes or creates staff membership. Stable subject ownership/allowance persists across sessions/reissued links. Linking cannot merge another subject's selections, face consent or search history.

**Foundation gate:** unchanged ADR-004 literally requires membership for authenticated tenant requests. Registered nonmember resource authorization remains provisional pending controlled Q-05/Q-21 ADR clarification and original URS §7 authorized-link interpretation. Do not implement it merely because these standards describe safe boundaries.

Jobs serialize minimal agency/actor/authorization/subject/lifecycle IDs, recreate and reauthorize context, clear it in finally, and reject stale generations. Dispatch after commit through durable intents where required. Bound attempts/timeouts/backoff and coordinate worker timeout/reservation; exact delivery/retry behavior is Q-14. External calls do not hold business DB locks.

Cache keys include tenant plus authorization/subject/permission version where relevant; private client results are not public/shared caches. Invalidate on revoke, unlink, account suspension and permission changes. Queued reports reauthorize at execution and delivery, not just enqueue.

Private storage keys/object metadata retain tenant/parent ownership. Validate immutable completion/checksum/type/size and isolate staging; late capabilities cannot overwrite accepted assets. Signed URLs expire independently: revoking a DB grant does not instantly invalidate issued object URLs or downloaded bytes. Delivery guarantees/formats/limits await Q-05/Q-13; no public-bucket fallback.

Platform-owned and agency-owned integrations require explicit authorized tenant/purpose/account bindings, secret references, verified callbacks and redacted audit. Agency users cannot retrieve shared platform secrets. Account ownership is not resource permission; actual accounts/providers/regions/triggers remain Q-18.

Face ports stay provider-neutral under ADR-005. AWS and commercially licensed self-hosted Python are benchmark candidates, no production winner. Richa's Python interpretation awaits joint addendum acceptance; Q-11 protocol/thresholds and Q-12 privacy/license/data-use/deletion gates precede processing. Enforce authorized-gallery/subject scope, consent and generation fencing including provider deletion/late artifacts; no biometric processing or future AI/camera workflow is authorized by this guide.

## Open questions and review

Joint review, Q-05/ADR-004/link semantics, detailed roles, ten deferred Q decisions, privacy/legal/retention, numeric NFR/recovery targets, deployment runtime policy and frontend package choices remain open. This document does not resolve them. PostgreSQL stays APPROVED=no and hosted CI is not newly verified.

Use the [Ready/Done checklist](definition-of-done.md) for each future authorized task. Record approval/revision history here only with actual evidence; no Phase 0.5 standards approval is recorded.

## Phase 0.5 verification and handoff — 2026-11-27

Phase 0.4 prerequisite review found completed reconciliation, 11 owner-selected directions and ten deferred decisions, with joint approval still pending. This explicitly authorized standards task therefore completes provisionally; it does not certify implementation readiness.

Verification: 100 functional and 12 NFR original wording cells matched the original attachment directly, whose SHA-256 remains DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B. Accepted ADRs and existing Phase 0.4 requirement/design sources remain unchanged, except the module catalogue gains standards cross-references. The Boost-managed AGENTS block is preserved. Pre-task hash comparisons show only authorized Markdown changes; application/configuration, private files, dependencies and PostgreSQL guards remain untouched. Private approval was checked as no without exposing credentials.

All 113 local link occurrences checked resolve, including section anchors and the root-relative Boost generation fragment. Four embedded PHP examples passed PHP 8.5 stdin syntax lint without writing/executing implementation files; referenced hypothetical classes are not runtime/static-analysis verified. Tables/fences and the single Mermaid flowchart's node/edge grammar passed structural checks. No Mermaid renderer is installed; visual/full-render verification was unavailable. git diff --check passed and untracked guides were reviewed.

Pest, application PHPStan/Pint, Composer validation/audit, hosted CI, PostgreSQL, migrations, face evaluation and backup/restore were not run for this Markdown-only task. Historical quality results remain historical; installed-version inspection is not an advisory or behavior test.

**PHASE 0.5 — PROVISIONAL STANDARDS COMPLETE, PENDING APPROVAL.** Review these conventions and resolve or explicitly gate joint-owner/business/security/infrastructure blockers before any separately authorized Phase 0.8 or Phase 1 work.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.
