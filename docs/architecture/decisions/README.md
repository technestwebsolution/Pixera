# Architecture Decision Records

These records capture the approved Phase 0 architecture decisions for Storix. They describe architectural direction and implementation constraints; they do not replace the URS, which remains the source of business requirements.

All records are accepted as of 2026-11-22. The application is currently an early Laravel skeleton, so statements about future modules, Vue screens, tenant persistence, and face-recognition benchmarking are plans or guidelines rather than claims of completed implementation.

| ADR | Decision |
| --- | --- |
| [ADR-001](ADR-001-modular-monolith.md) | API-first modular monolith |
| [ADR-002](ADR-002-domain-repository-pattern.md) | Domain-level repository contracts with Eloquent implementations |
| [ADR-003](ADR-003-laravel-vue-api-first.md) | Vue in the Laravel repository consuming versioned REST APIs |
| [ADR-004](ADR-004-shared-database-multi-tenancy.md) | PostgreSQL shared-database multi-tenancy with explicit agency context |
| [ADR-005](ADR-005-face-recognition-provider-benchmark.md) | Benchmark AWS Rekognition against a commercially licensed self-hosted Python model |

Open questions are recorded in each ADR and must be resolved through subsequent decisions or implementation planning. No face-recognition benchmark is represented as completed by these documents.
