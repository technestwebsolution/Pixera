# Pixera Definition of Ready, Done and module checklist

Status: **PROVISIONAL Phase 0.5 checklists, pending approval**. Unchecked items below are reusable templates, not recorded approvals or completion evidence. The [Phase 1 entry gate](implementation-roadmap.md#phase-1-entry-gate) still applies.

## Definition of Ready

- [ ] Task outcome, original URS IDs, acceptance criteria and explicit non-scope are known; criteria are approved for the behavior being implemented.
- [ ] Read accepted ADRs, addendum, selected directions and decision/deferred gates; every relevant detail is approved or an explicit fence keeps dependent work out.
- [ ] Record actual joint approval where required; no Richa-only direction or provisional standard is represented as joint signoff.
- [ ] Name module owner, public consumers, reviewer and coordinated developer assignment; neither richa/brijesh allocation is inferred.
- [ ] Resolve compatibility/schema/API/provider dependencies and affected cross-module contracts; no deferred formula/status/proof embedded in a DTO.
- [ ] Specify member/G/R authorization and tenant/subject/parent boundaries, abuse/CSRF/storage/queue/privacy impacts and negative cases.
- [ ] Resolve Q-05/ADR-004/source-link gate before registered-client nonmember authorization; no contact-based auto-access.
- [ ] Approve required data retention/consent/provider/licensing handling before relevant processing, particularly any biometrics.
- [ ] Verify runtime/tooling and approved dependencies; proposed Vue/router/store/test-runner choices are not installed assumptions.
- [ ] Identify safe test infrastructure and meaningful test plan. PostgreSQL-dependent work remains blocked until live verification/operation approval; APPROVED=no is not bypassed.
- [ ] Confirm branch/status, preserve existing edits and explicitly authorize implementation scope. Standards documentation alone does not make a task Ready.

## Definition of Done

- [ ] Authorized behavior satisfies the reviewed criteria and original IDs; no speculative functionality, silently resolved Q decision or hidden layer.
- [ ] Owner/module boundaries, meaningful repositories, thin controllers, typed/validated DTOs, explicit Resources and transaction/concurrency rules are respected.
- [ ] Server authorization, tenant/parent/subject validation, session/CSRF and denied cross-tenant/same-gallery access are tested where affected.
- [ ] Tests exercise changed decisions/failures, including applicable financial history, idempotency, stale/revoked jobs, private media, provider uncertainty and regressions.
- [ ] PostgreSQL-dependent checks ran only on approved isolated infrastructure; otherwise the task is explicitly blocked/partial for that behavior. SQLite is not substitute evidence.
- [ ] Relevant tests, PHPStan level 5, Pint, Composer validation/advisory and existing CI/export checks pass as applicable; exact failures/skips are reported. No baseline/broad ignores hide errors.
- [ ] Formatting follows AGENTS/Boost while preserving unrelated edits. Read the formatter's diff; no generated/secret/private runtime artifacts leak into source/export.
- [ ] Update API/contracts/docs/traceability with actual evidence only; planned tests are not executed tests. Review local links and git diff --check.
- [ ] Review full task diff/untracked additions, compatibility and safe forward/rollback plan; no application/environment/database change beyond authorization.
- [ ] For integration/release, qualified review and required owner/consumer approvals are recorded; readiness is explicit, not inferred from local tests. Authorized investigation/documentation may finish with review explicitly pending; that is not approval to integrate or release.
- [ ] Hand off changed/created files, verification results, risks, deferred work and blockers; commit/push/merge/release only if explicitly authorized.

For a documentation-only task, relevant completion is source/ADR/decision consistency, preservation, example/link/diagram/whitespace checks and review. Application quality gates need not be rerun unless application/configuration changed. Do not mark a business feature Done because documentation checks pass.

## Module implementation checklist

Copy or reference these items in the future authorized task/PR, without creating every directory automatically:

- [ ] Map owner module and original IDs; list selected/deferred Q dependencies and latest approval milestones.
- [ ] Inventory public DTO/contracts, API operations and consuming modules; avoid cyclic DI and internal ORM imports.
- [ ] Define global versus tenant records, mandatory tenant keys, exact parent/subject/user tuples and identity-versus-resource authorization.
- [ ] Review key/money/time/state choices; approve schema/index/constraint and data/backfill/history plans before writing migrations.
- [ ] Register only necessary provider bindings, policies and one route path; coordinate central migrations/factories and test discovery.
- [ ] Design synchronous transaction/idempotency/audit/outbox boundary and asynchronous context/retry/deletion behavior.
- [ ] Review private upload/delivery, cache scope/invalidation, reporting, integration ownership/secrets and privacy/retention impact.
- [ ] Add success, role-denial, missing scope, other tenant, nested-parent, same-gallery other-subject and lifecycle/concurrency tests as applicable.
- [ ] Plan disable/replace/remove and backward compatibility without destroying financial/consent/audit history.
- [ ] Run applicable [quality gates](quality-gates.md#phase-05-quality-policy); update evidence, review consumers and follow [collaboration workflow](collaboration-workflow.md).

## Current readiness and open questions

Phase 0.4 reconciliation exists but remains pending joint approval. Ten module decisions, detailed role/linking/privacy rules, ADR-004/source-link clarification, NFR/recovery values and conditional allocations remain unresolved. PostgreSQL verification and hosted CI remain deferred. Deployment PHP policy, Vue/router/store/typing/UI/i18n/test-runner choices and additional roles for master/feature remain Open Questions.

This checklist approves none of these. Phase 0.5 remains provisional; do not begin Phase 0.8 or Phase 1.
