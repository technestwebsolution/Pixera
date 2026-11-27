# ADR-001: API-First Modular Monolith

- Status: Accepted
- Date: 2026-11-22

## Context

Pixera is a Laravel 13 application currently at an early skeleton stage. The system is expected to grow across distinct business capabilities while retaining a coherent product, deployment model, and security boundary. The repository contains the Laravel application, API routes, Vite entry points, database migrations, and tests; business modules have not yet been implemented. The URS remains the source of business requirements.

## Decision

Pixera will use an API-first modular monolith. Business capabilities will be organized as modules within one Laravel application and one deployable codebase. Each module owns its domain rules, application workflows, persistence concerns, API surface, and tests as appropriate.

Module boundaries are business boundaries, not merely folders. A module should expose deliberate application-level contracts and should not reach into another module's internal models, queries, or implementation details. Cross-module communication is permitted through explicit contracts, Actions, domain events, or other documented application interfaces. Direct database access across ownership boundaries is prohibited except for explicitly agreed reporting or infrastructure concerns.

The initial deployment will remain a monolith. A module may later be extracted into a service only when operational, scaling, reliability, ownership, or isolation needs justify the cost and the boundary is sufficiently stable.

## Alternatives considered

- Microservices from the beginning.
- A flat Laravel application without explicit module boundaries.
- A separate backend and frontend repository with independently deployed services.

## Reasons for the decision

The modular monolith provides clear ownership and future separation seams without introducing distributed transactions, network failure modes, duplicated authentication, multiple deployment pipelines, or premature operational overhead. It also fits the current Laravel repository and the small amount of implemented functionality.

## Consequences

The team must actively protect module boundaries and document cross-module contracts. A shared runtime simplifies local development, transactions, and deployment, but a defect or resource issue can affect the whole application. Extraction later will require disciplined interfaces, observability, and migration planning.

## Security considerations

Authorization must be enforced at the application boundary and within module workflows; module separation is not itself an authorization control. Cross-module calls must preserve the authenticated user and active tenant context. Sensitive data must not leak through broad model serialization, internal queries, or undocumented endpoints.

## Implementation guidelines

- Define modules around business capabilities and assign one owner for each module's rules and data.
- Keep controllers thin; route requests into application Actions or Services.
- Communicate across modules through explicit interfaces, events, or documented DTOs.
- Do not import another module's Eloquent model merely to perform convenience queries.
- Give each module focused feature and integration tests, including authorization and tenant-boundary tests where relevant.
- Treat API contracts, events, and shared infrastructure as versioned or compatibility-sensitive interfaces.

## Open questions

- Which business modules and ownership assignments will the URS establish?
- Which module boundaries should eventually become independently deployable, if any?
- What observability and operational thresholds will justify extracting a module?
