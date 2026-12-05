# Pixera module development guide

Status: **PROVISIONAL Phase 0.5 conventions, pending approval**. Nine module boundaries are conditionally retained under Q-21, not implemented folders. [Coding standards](coding-standards.md) own PHP/API/database/security rules; [ADR-001](../architecture/decisions/ADR-001-modular-monolith.md) and [ADR-002](../architecture/decisions/ADR-002-domain-repository-pattern.md) govern architecture.

## Proposed directory structure

~~~text
app/Modules/ExampleModule/
  Actions/
  Contracts/
  DTOs/
  Enums/
  Events/
  Exceptions/
  Http/
    Controllers/
    Requests/
    Resources/
  Jobs/
  Listeners/
  Models/
  Policies/
  Providers/
  Repositories/
  Services/
  Routes/
    api.php

database/migrations/                 # central discovery; owner documented
database/factories/ExampleModule/     # existing Database\Factories namespace
database/seeders/                     # only justified approved fixtures
tests/Unit/Modules/ExampleModule/
tests/Feature/Modules/ExampleModule/
tests/Feature/Postgres/ExampleModule/
~~~

ExampleModule is a hypothetical naming example, **not a tenth business module**. Namespace mirrors the path: App\Modules\ExampleModule\Http\Controllers\RecordController. Reuse the [nine-module catalogue](../modules/README.md); do not move the existing global User or skeleton code without an approved compatibility plan.

No directory is required merely to satisfy this tree. Required for a real module are a named owner, requirement/decision mapping, explicit public boundary, scoped authorization/persistence and relevant tests. Create concrete folders only when the authorized use case requires them. HTTP modules need Controllers/Requests/Resources for their actual transport; repositories need Contracts/Repositories only when meaningful. Events, Listeners, Services, DTOs, Enums, Jobs and Exceptions are optional. Providers/Routes are needed only when the module has bindings/routes/explicit registrations. No empty provider, forwarding service or model-per-table scaffold.

## Layer responsibilities

| Layer | Owns | Avoid |
| --- | --- | --- |
| Controller | HTTP input/output coordination; call owner Action/query | DB queries, transaction workflows, provider SDKs, business calculations |
| Form Request | Input validation, allowed fields and request-level authorization | Trusting tenant IDs, arbitrary mass assignment, race guarantees |
| Resource | Explicit permitted fields and loaded relationship representation | Raw models, lazy-query surprises, credentials/biometrics |
| Action | One meaningful business use case, policy/state checks and transaction | Generic CRUD dispatcher or a method that merely forwards |
| Service | Cohesive reusable domain/application capability | Universal BaseService or service-per-model convention |
| Repository contract / implementation | Domain persistence intent / scoped Eloquent query details | Universal CRUD wrapper, leaking builders or hidden commits |
| Model | Persistence relationships/casts/local scopes | HTTP access, broad module orchestration or invisible external effects |
| DTO / value object | Explicit data / meaningful invariant | Mirroring every model or settling deferred business rules |
| Policy | Capability, membership/assignment/resource/subject authorization | Frontend permissions or role-name bypass |
| Middleware | Authenticate and establish verified request context | Sole authority for every nested use case |
| Event / listener | Committed fact / explicit reaction | Hidden circular writes or publishing uncommitted outcomes |
| Job | Bounded asynchronous work with fresh scope and lifecycle checks | Stale serialized model authority, secrets, infinite retries |
| Enum / exception | Approved finite vocabulary / named expected outcome | Invented states or generic failure swallowed as success |
| Provider | Explicit container/policy/route registrations | Business queries at bootstrap, implicit package discovery assumptions |

Thin controllers and focused Actions do not require a layer for every call. A simple approved read can invoke a domain query contract directly. Reuse an existing capability before introducing another interface.

## Registration and discovery

Laravel 13 currently registers application providers in bootstrap/providers.php. When implementation is separately authorized, explicitly register ExampleModuleServiceProvider there once. register() binds contracts; boot() registers explicit model policies and module route loading. Do not issue business queries, contact providers, resolve a tenant or perform data writes while booting.

For module routes, provider loadRoutesFrom points to Routes/api.php; the route file applies the existing api middleware and one api/v1 prefix plus approved authentication/context middleware. Do not also register the same file in bootstrap/app.php. The root API file already receives an api prefix through the current bootstrap: inspect both paths to prevent doubled prefixes/routes. Use route:list only when authorized execution cannot touch an unsafe DB; cache behavior needs its own future verification.

Bind owner contracts to Eloquent implementations in the owner provider. Register module policies explicitly using Gate::policy rather than relying on discovery across unusual folders. Named application configuration belongs in existing config/ files when needed; use unique module keys, secret references and config() consumers. No module-local config directory/loader or module package is selected.

Central database/migrations remains the chosen provisional discovery convention, matching existing architecture. Annotate each migration's owner and original IDs in review/docs; do not load the same migration through both central and module providers. Module model factories can use existing database/factories/<Module> namespace with explicit association; do not assume discovery works for relocated models. Pest suite discovery stays under current Unit/Feature/Postgres roots; only the existing PostgreSQL profile selects its directory.

## Public interfaces and dependency control

Owner modules alone mutate their facts. Expose narrow contracts, typed DTOs and committed/versioned events. Do not import another module's Eloquent models, builders or internal tables for convenience. Explicit reporting/infrastructure exceptions need documented owner review, scope and tests; a cross-module FK is not permission for an ad hoc join.

Maintain a dependency list and review both call and DI construction graphs. Bookings/Finance may exchange narrow read contracts without constructors eagerly depending on each other. Multi-owner orchestration belongs to an explicit owning Action/coordinator using public contracts and shared local transaction where appropriate; no loop of callbacks, remote HTTP inside this monolith, or distributed transaction machinery.

~~~mermaid
flowchart LR
  HTTP["HTTP request and verified context"]
  Action["Owner action and policy"]
  Contract["Public domain contracts"]
  Persistence["Scoped Eloquent repository"]
  Effects["Committed events and bounded jobs"]
  HTTP --> Action
  Action --> Contract
  Contract --> Persistence
  Action --> Effects
~~~

Context contracts distinguish agency member, guest G and registered R; no union of permissions or contact-based linking. Registered nonmember authorization is still blocked by Q-05/Q-21 ADR-004/source-link reconciliation. Provider-neutral face interfaces remain governed by ADR-005.

## Module lifecycle and compatibility

| Operation | Required procedure before an authorized change |
| --- | --- |
| Add | Map URS/decisions, data/permissions, public callers and tests; pass Ready checklist; add only necessary files and explicit registrations |
| Modify | Identify every consumer/event/DTO/schema/API change; preserve compatibility or approve a migration/deprecation window; add regression evidence |
| Disable | Define route/command/provider/scheduler/queue effects and dependent failure behavior; drain/fence outstanding work; retain read/history/cleanup access required by policy |
| Replace | Approve contract adapter/migration mapping, dual-read/write if justified, reconciliation/cutover and recovery; never silently reinterpret money/consent |
| Remove | Inventory routes, bindings, policies, jobs, schedules, storage, provider artifacts, dependencies and retention obligations; separately authorize destructive operations |
| Migrate data | Validate tenant/parent keys, bounded restartability, audit and reconciliation; preserve immutable financial/history and deletion provenance |

Deleting a directory is not uninstallation. Historical payments/quotes/audit/consent obligations survive module changes; no cascade deletes or dropping populated tables to tidy a module. Version public contracts/events additively where possible; breaking changes require named consumer migration and deployment order. Disabled modules/providers reject dependent operations explicitly rather than falling back to unrestricted data.

Use the reusable [module implementation checklist](definition-of-done.md#module-implementation-checklist); no lifecycle procedure here authorizes scaffolding, migrations or database execution.
