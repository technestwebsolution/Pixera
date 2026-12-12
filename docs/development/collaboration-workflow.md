# Pixera developer collaboration workflow

## Current owner-directed allocation — 2026-12-03

For all P1-01–P1-14 work, Richa is now the implementer and canonical membership-contract/persistence owner. Antigravity is assigned the subsequent independent review; its actual execution remains pending. This supersedes earlier six/eight reciprocal assignments for current work without deleting their history. No external Brijesh handoff is required. [Current allocation](phase-1-implementation-plan.md#current-owner-amendment--2026-12-03) and [recorded authority](foundation-approval.md#consolidated-registrationlogin-milestone--owner-amendment-2026-12-03) govern the login milestone.

Richa continues on richa; development remains the integration branch and main remains stable. Historical brijesh branch instructions below are retained for any separately authorized future collaboration, not as a current implementation dependency. Do not infer new duties for master/feature branches. Independent review, relevant operational gates and explicit commit/push/merge authorization remain required; implementation ownership does not waive them.

Final Phase 0.9 owner report (2026-11-28): Richa confirms Brijesh accepted the 15-item checklist and unchanged six-Richa/eight-Brijesh allocation, with reciprocal review. [Current approval evidence](foundation-approval.md#final-joint-approval-evidence) supersedes earlier pending-only allocation/checklist statements. Exact bounded contracts, actual agent/source evidence and separate coding authorization remain fenced; PostgreSQL remains approval=no and database-dependent work is deferred. No merge/publication or business-detail approval is inferred.

Latest Q-21 direction (2026-11-28): both Richa and Brijesh implement separate dependency-safe packages in parallel and cross-review. No developer is permanently the implementer or reviewer. Each assignment, shared-file owner and review responsibility awaits both developers. Shared contracts precede parallel coding; see the [revised plan](phase-1-implementation-plan.md). Existing branch/integration rules below remain unchanged.

Status: **PROVISIONAL Phase 0.5 process conventions, pending approval**. Preserve existing branches and actual user authorization; this document does not perform Git operations or configure protected-branch rules.

## Existing branch model

| Branch | Recorded direction / unresolved role |
| --- | --- |
| richa | Richa's personal development branch |
| brijesh | Brijesh's personal development branch |
| development | Integration branch for reviewed developer work |
| main | Stable releases after approved integration and acceptance |
| master | Existing branch; additional responsibilities remain owner-defined |
| feature | Existing exact branch name; additional responsibilities remain owner-defined |

Proposed integration sequence is personal branch → reviewed development integration → approved main release. It does not authorize a merge, mandate a Git merge strategy or make master/feature aliases for another branch. Do not rename/delete/recreate branches or invent release duties for those two names. CI watches all six exact names; that is not a deployment/merge policy.

## Task and personal branch workflow

1. Read task scope, URS/ADRs/selected directions and Ready gate. Inspect branch/status and existing diffs; preserve all prior work and private files.
2. Stay on the requested developer branch. Coordinate files/contracts/migrations before editing. New branches/worktrees require task authorization; follow host/project naming when explicitly requested, not by silently switching branch.
3. Agree owner module, public contracts, review partner and data/schema sequencing. Proposed richa/brijesh allocations in the roadmap are not accepted assignments.
4. Implement only separately authorized scope, record original IDs/decision gates, add meaningful tests and update canonical docs.
5. Review all task changes and existing uncommitted files separately; run applicable gates and report failures/limitations. Do not include another developer's unrelated edits in a commit.
6. Commit/push/open PR/integrate/release only when expressly requested. Owner authorization persists for the actual agreed scope; no redundant permission prompt after an authorized step.

## Proposed commit and PR conventions

When committing is authorized, use concise imperative messages with scope, e.g. docs(standards): document tenant query rules or fix(media): deny revoked delivery. A conventional prefix is proposed, not an installed commit hook. Explain meaningful behavior and breaking changes; never include credentials/private links.

PR description: concrete problem and resulting behavior, original IDs/Q decisions, module/interface/schema/API effects, security/tenant boundaries, meaningful verification with exact pass/fail/skipped evidence, compatibility/deployment/rollback concerns and unresolved blockers. Link canonical documentation, not conversation-only assumptions.

Require at least one qualified peer review before integration; both owners must review scope/ADR changes requiring joint approval. Name reviewer/approval evidence rather than assuming either developer signed. Review correctness, authorization/isolation, history/privacy, query cost, migration ordering, tests and scope. No approval count/tooling/branch-protection setting is configured here.

Integrate through development only after authorized review and applicable gates. Promote to main only with explicit release authorization, approved acceptance evidence and outstanding-risk disposition. Never claim hosted CI passed based on a local parser/test run. No automatic production exclusion for requirements absent from an increment.

## Conflict and migration coordination

Do not reset, force-push, rewrite history, discard files, switch another developer's branch or run destructive cleanup to resolve a conflict. Identify both intended changes, coordinate the owner/consumer contract, perform an authorized resolution and rerun affected tests. Rebase/merge/history actions need explicit authorization and a concrete reviewed result.

Each migration has one named coordinating owner, unique timestamp/name, agreed parent-key types/constraints and deployment sequence. Avoid parallel edits to the same shared migration/contract. Already shared migrations remain immutable; cross-module schema changes need both owners' review and compatibility/backfill planning. No migration is executed until safety and operation approvals pass.

Use the [Definition of Ready/Done and module checklist](definition-of-done.md), [testing strategy](../testing/testing-strategy.md#phase-05-testing-standards) and [quality gates](quality-gates.md#phase-05-quality-policy). Meeting a checklist is not permission to commit, integrate or begin Phase 1.

## Current agency administration milestone — 2026-12-03

Richa implements the complete approved administration/team-management milestone on richa. Antigravity must independently review the actual diff, security tests, migration evidence and pending proof/concurrency gates. There is no Brijesh contract dependency. Prior allocation history is retained, not silently reassigned retroactively. No staging, commit, push, merge or automatic final acceptance is authorized.
