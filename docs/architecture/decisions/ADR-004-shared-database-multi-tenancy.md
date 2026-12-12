# ADR-004: Shared-Database Multi-Tenancy

- Status: Superseded for business database placement by [ADR-006](ADR-006-database-per-tenant.md) on 2026-12-08. Historical decision retained below; explicit agency context and authorization safeguards remain applicable.
- Date: 2026-11-22

## Context

Pixera must support users who may belong to multiple agencies. The current Laravel skeleton has no organization, membership, tenant, or tenant-owned business tables yet. The architecture therefore needs to establish the isolation model before those modules and migrations are created.

## Decision

Pixera will use shared-database multi-tenancy. Agencies are the tenant boundary. A user may have memberships in multiple agencies, with membership attributes defining whether and how the user may act for each agency. Each authenticated request that accesses tenant-scoped functionality must resolve one active agency context from the authenticated user's valid memberships.

Tenant-owned records will carry an explicit agency/tenant key and will be queried through scoped application boundaries. Global records must be identified deliberately; they must not be treated as tenant-owned by accident. Authorization will combine user identity, membership, role or permission, active tenant, and resource ownership or policy rules.

## Alternatives considered

- One database and schema per agency.
- A separate database server or deployment per agency.
- A single shared database with tenant context inferred only from client input.

## Reasons for the decision

A shared database reduces operational overhead and supports consistent reporting and administration while allowing users to belong to multiple agencies. Explicit tenant keys and server-side context can provide strong logical isolation without the migration and provisioning complexity of separate databases.

## Consequences

Every tenant-owned table, query, job, event, export, cache key, and file path must account for tenant context. Shared infrastructure is simpler, but an omitted scope can become a cross-tenant data exposure. Database constraints and automated isolation tests are mandatory parts of feature development.

## Security considerations

Never trust an agency identifier supplied by the client without checking membership and authorization. Resolve the active agency server-side, reject ambiguous or unauthorized context, and prevent users from switching into agencies where they lack membership. Enforce composite uniqueness and foreign keys where appropriate, scope queues and scheduled work, and ensure logs, notifications, exports, cache keys, and storage paths retain tenant context. Consider PostgreSQL row-level security only as a later defense-in-depth measure; it is not assumed by this decision.

## Implementation guidelines

- Model agencies, users, and memberships explicitly; support multiple memberships per user.
- Define an active-tenant resolution mechanism for web requests, API requests, commands, jobs, and events.
- Add a non-null tenant key to tenant-owned records unless a documented exception applies.
- Apply tenant scopes in repositories and policies, and validate resource ownership within the active agency.
- Use PostgreSQL foreign keys, composite unique constraints, and indexes that include the tenant key where useful.
- Write tests proving that users can access permitted agencies and cannot read, modify, infer, export, or enqueue work for another agency.
- Include cross-tenant isolation tests for direct endpoints, nested resources, background jobs, search, reporting, caching, and file access as those capabilities are implemented.

## Open questions

- What agency roles, permissions, and membership lifecycle does the URS require?
- How will the active agency be selected in browser, API, command, and background-job contexts?
- Which data is genuinely global rather than agency-owned?
- Will PostgreSQL row-level security be adopted as defense in depth after the application scoping model is established?
