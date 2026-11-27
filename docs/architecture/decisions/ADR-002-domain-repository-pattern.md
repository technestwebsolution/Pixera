# ADR-002: Domain-Level Repository Contracts with Eloquent Implementations

- Status: Accepted
- Date: 2026-11-22

## Context

Pixera will use Eloquent for persistence in its Laravel modular monolith. Domain workflows need stable ways to load and persist domain data without coupling every use case to Eloquent query details. The repository should improve domain boundaries and testability, not add an abstraction to every table or duplicate the ORM.

## Decision

Repositories will be defined at the domain level as contracts expressing meaningful access needed by a module. Eloquent-backed implementations will live in the infrastructure or persistence side of that module and will be bound to the contracts through Laravel's dependency injection container.

Application Actions coordinate one business operation. Services are reserved for cohesive domain or application capabilities that do not fit a single Action. DTOs carry validated, explicit data across application boundaries; they are not replacements for domain entities or arbitrary arrays. A repository is appropriate when a use case needs a meaningful collection, aggregate, lookup, or persistence boundary whose implementation should be replaceable or hidden. It is not appropriate as a generic wrapper for every Eloquent method.

## Alternatives considered

- Inject Eloquent models and query builders directly everywhere.
- Create generic `BaseRepository` and CRUD repositories for every model.
- Use a full data mapper or a non-Eloquent persistence layer from the outset.

## Reasons for the decision

Domain-level contracts keep business workflows focused on intent and allow tests to substitute a persistence boundary. Eloquent remains the practical Laravel implementation, while avoiding meaningless abstractions and preserving the ability to change a particular persistence strategy when justified.

## Consequences

There will be additional interfaces, bindings, and implementation code for repositories that are genuinely needed. Poorly designed contracts can become leaky or mirror Eloquent, so each contract must be driven by a domain use case. Simple read-only queries and uncomplicated model operations may remain close to the application layer when no repository boundary adds value.

## Security considerations

Repository methods must enforce or require the tenant and authorization scope relevant to the use case. They must not expose unscoped cross-tenant queries by default. DTOs and API resources should expose only approved fields, and repository implementations must avoid accidental mass assignment, insecure filtering, or loading sensitive relationships unnecessarily.

## Implementation guidelines

- Name contracts after domain intent, such as `AttendanceRecordRepository`, not `ModelRepository`.
- Keep contracts in the owning module's domain/application area and implementations in its infrastructure/persistence area.
- Inject contracts into Actions or Services; bind implementations in an appropriate service provider.
- Return domain-oriented results or typed DTOs where that improves the boundary; do not leak query builders.
- Keep transactions around business operations, not inside arbitrary low-level CRUD methods.
- Use Eloquent relationships and query scopes inside implementations, with authorization and tenant constraints explicit.
- Add focused tests for Actions and repository implementations rather than testing an abstraction with no business value.

## Open questions

- Which repositories will be justified by the final URS and module workflows?
- Will any high-volume read paths require dedicated query objects or projections?
- Which service provider will own bindings once modules are introduced?
