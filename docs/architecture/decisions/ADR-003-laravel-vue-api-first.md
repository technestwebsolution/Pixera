# ADR-003: Laravel and Vue in One Repository with Versioned APIs

- Status: Accepted
- Date: 2026-11-22

## Context

The current repository is a Laravel application with Vite entry points, but a Vue frontend has not yet been implemented. The product needs a browser experience while preserving a future path for mobile clients and other consumers. The current API contains only the Laravel starter Sanctum route, so this ADR defines direction rather than claiming a completed frontend or API contract.

## Decision

Vue will be integrated into the same Laravel repository and built with the repository's frontend tooling. The frontend will consume versioned REST APIs exposed by Laravel rather than relying on server-rendered views as its primary application contract. API versions will be explicit, beginning with a documented `v1` boundary when product endpoints are introduced.

Sanctum will be the approved Laravel authentication mechanism for first-party browser and token-based API access, using the flow appropriate to the client. API responses, validation errors, pagination, authorization failures, and resource representations must be documented and kept backward compatible within a version.

## Alternatives considered

- A server-rendered Laravel frontend with no API-first contract.
- A separate Vue repository and independently deployed frontend from the outset.
- An unversioned REST API whose response shape changes in place.

## Reasons for the decision

One repository keeps the initial development, testing, ownership, and deployment path simple while allowing Vue to evolve independently from backend internals. An API-first contract enables mobile and other clients later, and versioning makes intentional compatibility changes visible.

## Consequences

The team must maintain API contracts, client-side state and error handling, CORS or same-origin decisions, and coordinated frontend/backend releases. Some simple server-rendered pages may remain where appropriate, but they must not become an accidental substitute for the defined API boundary.

## Security considerations

Use Sanctum, secure cookie/session settings for first-party browser authentication, token abilities and expiry where tokens are used, CSRF protection for cookie-authenticated requests, and authorization policies on every protected resource. Validate input on the server, avoid exposing internal model fields, rate-limit sensitive endpoints, and treat tenant context as server-controlled rather than trusting a client-supplied tenant identifier.

## Implementation guidelines

- Keep Vue source and Laravel integration in the existing repository and Vite structure.
- Introduce API routes under an explicit version prefix and use stable resource representations.
- Use Laravel API Resources or an equivalent established response convention.
- Keep controllers thin and delegate business operations to module Actions or Services.
- Define authentication, authorization, pagination, validation, and error response conventions before adding broad frontend screens.
- Add contract and feature tests for API behavior; do not assume the Vue client is already implemented.

## Open questions

- Which Vue version, component conventions, and state-management approach will be selected when frontend work begins?
- Will the browser use same-origin Sanctum cookies, personal access tokens, or both?
- Which API resources and compatibility guarantees will the URS require for mobile clients?
