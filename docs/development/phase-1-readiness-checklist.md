# Pixera final bounded-task readiness checklist

## Current registration/login milestone — 2026-12-03

This current owner-authorized milestone supersedes historical allocation/registration gates below only for its expressly recorded scope. Richa implements all P1-01–P1-14 work; Antigravity is the subsequent independent reviewer. No Brijesh handoff is required. [Authority and amendments](foundation-approval.md#consolidated-registrationlogin-milestone--owner-amendment-2026-12-03) and [operational activation/acceptance](identity-runtime-activation.md) are current references; earlier rows remain historical or future-work gates.

- [x] Original local URS SHA256 matches the authoritative recorded checksum; no source wording changed.
- [x] Canonical MembershipAccess, real Eloquent persistence, atomic public registration and minimal customizable-role dashboard authorization implemented.
- [x] Native first-party session/CSRF flow, explicit agency selection and server-protected dashboard implemented and isolated tests passed.
- [x] Specific development migration approved and applied to storix/public on 127.0.0.1:5432; seven tables and scoped constraints verified read-only.
- [x] Separate local-only activation approved; only two ignored .env flags changed, with credentials/APP_KEY/ACL preserved.
- [x] Both testing profiles force runtime flags off; isolated backend suite 298/644, frontend suite 34 and production build passed.
- [ ] Real PostgreSQL account-registration/login/logout browser acceptance; no accounts were created by this execution.
- [ ] Antigravity independent source review and final acceptance.
- [ ] Isolated testing service/role/TLS/ownership/cross-database denial verification and separately approved guarded PostgreSQL persistence/concurrency tests. PGSQL_TEST_APPROVED=no remains unchanged.
- [ ] Configured PHPStan verification before integration; no recovery attempted.
- [ ] Remaining Phase 1 modules/lifecycle/platform/invitation/audit/recovery/delivery and hosted integration/release gates applicable to their later work.

Local migration/activation is not production readiness: the current development connection is privileged and non-TLS; deployment requires an appropriate runtime credential/TLS policy. Original independent source comparisons for other workstations are not fabricated. No commit/push/merge or automatic phase completion is implied.

Recorded **2026-11-28**. **PHASE 0.9 — TECHNICALLY READY, SPECIFIC APPROVAL EVIDENCE PENDING**.

The [final approval record](foundation-approval.md#final-joint-approval-evidence) binds the supplied final prompt to Richa's report of Brijesh's 15-item approval and the earlier both-owner confirmation. Do not repeat that checklist. Previously missing final prompt is now supplied. **Coding remains explicitly unauthorized during this execution.**

## Completed applicable checks

- [x] richa branch and dirty-tree baseline captured; prior work preserved.
- [x] Final attached prompt located and hashed; owner-reported checklist/direction/allocation approval recorded.
- [x] Local authoritative original URS checksum matches DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B; all 112 texts preserved.
- [x] Same-source review approval recorded as owner-reported; no Brijesh digest or direct signature invented.
- [x] All 21 decisions, 11 directions, ten deferred IDs, nine modules and 134 API rows retained.
- [x] Exact P1-01/pure P1-12 scopes and disjoint candidate files prepared, not implemented.
- [x] Existing allocation accepted as owner-reported: six Richa/eight Brijesh, reciprocal review.
- [x] Current Codex supplied/manual instruction consumption and active application evidenced; no automatic filesystem discovery or Antigravity claim.
- [x] Composer strict validation and platform checks passed.
- [x] Installed/locked versions plus source/dist references match 136/136, zero extras.
- [x] Isolated SQLite Pest: 49 tests / 63 assertions passed.
- [x] PHPStan configured level 5: zero errors; Pint check-only passed.
- [x] Composer current locked audit: zero known advisories.
- [x] PostgreSQL profile/guards/approval=no preserved, with no connection or migration.

These checked boxes describe the actual scope stated, not full product acceptance or implementation authority. Sandbox file/DNS failures were followed by successful authorized isolated retries; no failure is silently counted as a pass.

## Task-specific remaining readiness evidence

| Evidence | P1-01 | Pure P1-12 | Exact next evidence/action |
| --- | --- | --- | --- |
| Business direction / bounded scope | Owner-reported accepted | Owner-reported accepted | No repeat questionnaire |
| Implementer / reviewer | Richa / Brijesh, reported accepted | Brijesh / Richa, reported accepted | No changed assignment proposed |
| Source review | Local original verified; review approval reported | Same | Record actual reviewed version/digest or authorized matching-byte handoff; do not attribute an observed checksum to Brijesh without evidence |
| Detailed developer handoff | Not evidenced | Not evidenced | Freeze the exact candidate names/ID/rejection contract and simulated-only request/receipt in the plan; no further general foundation phase |
| Actual implementation-agent loading | Current Codex supplied/manual reading applied | Brijesh session not observed | Verify the tool/session actually used; Antigravity prompt is in the approval record. An unused tool need not block a Codex-only lane |
| Local technical gates | All requested executable gates pass | Same baseline passes, no new implementation yet | Run focused tests and applicable gates after each future code slice |
| Explicit coding authorization | NOT RECEIVED | NOT RECEIVED | Separately authorize exact task(s), scopes/files and handoff; current task forbids code |
| PostgreSQL | Not needed for this pure slice | Not needed for this pure slice | Required only before database-dependent work |

No direct Brijesh approval artifact is demanded as a replacement for the accepted owner report. The missing corroboration is limited to same-source/digest and actual implementation-session/contract evidence required by the existing Ready gate.

## Affected-work fences retained

- Before database-dependent work: isolated test-role authentication recovery, private profile, TLS/server identity, attributes/memberships/database/schema ownership and forbidden CONNECT verification, guard validation, non-refreshing smoke and separately authorized migration checks. No operation here; APPROVED=no.
- Before affected authorization: exact role-combination/inheritance/delegation/schema/permission-catalogue/revocation and sensitive-data policies; protected Admin/concurrency detail; controlled ADR-004 nonmember-platform amendment approval/application.
- Before client/guest work: identity/link/proof/recipient/authorized-gallery-link semantics and future ADR/source clarification.
- Before evaluation/live integrations: exact Q-10 controlled Python clarification, Q-11 methodology/dataset/license and applicable Q-12 privacy; provider/account/region/proof/retry rules before live delivery. No production provider chosen.
- Before affected modules: Q-06/07/08/09/13/14/15/16/17 at the earliest dependent work; Q-11 remains deferred before face evaluation.
- Before frontend: actual tooling/dependencies/API/UI requirements; not a pure backend prerequisite.
- Before integration/release: authorized publication and actual hosted CI, applicable NFR targets/operational backup/restore/recovery and product acceptance. Keep historical credential exposure as residual risk.

## Final authorization fields

| Field | Actual disposition |
| --- | --- |
| Joint direction / applicable checklist approval | OWNER-REPORTED APPROVED |
| Directly collected Brijesh signature/date/checksum | Not supplied; not fabricated |
| Exact ADR/addendum replacement wording | Pending explicit scoped ratification/application; existing documents unchanged |
| P1-01 / pure P1-12 detailed contract handoff | Prepared, completion not evidenced |
| PostgreSQL-dependent readiness | NOT READY |
| Future module / release readiness | Not granted by this closure |
| Coding authorization | NOT RECEIVED |
| Foundation status | Local technical checks complete; reported governance acceptance recorded; specific evidence/handoff items retained |

## Final documentation verification

Final checks: **45 Markdown documents, 947 local links and 212 anchor references**, zero broken targets. Changed-document tables/fences/details balance pass. Exact **112 requirement texts**, authoritative URS checksum, **21 decisions / 11 owner-reported accepted directions / ten deferred IDs**, **134 unchanged API rows** and **14 work IDs / six Richa + eight Brijesh assignments** are preserved. git diff --check and changed/untracked whitespace pass.

Baseline comparison permits exactly seven existing documentation updates; zero out-of-scope file changes or new untracked files. All five accepted ADRs, controlled addendum, traceability, original source, application/config/dependencies, private profiles, PostgreSQL guards, audit evidence and five ZIP archives are unchanged. No full scanner re-audit, PostgreSQL connection, code, commit, push or merge.


<details>
<summary>Earlier approval and reconciliation records — preserved history; latest owner-reported approval and affected-work fences above govern</summary>

# Pixera revised readiness — member-first and joint approval

## Latest owner confirmation — 2026-11-28

**Joint owner approval REPORTED AND RECORDED.** The user explicitly confirms that Richa and Brijesh approved the referenced Phase 0.9 final foundation closure and implementation-readiness prompt, and authorizes its permitted activities. This is reported joint-owner evidence supplied in this chat, not independently collected signatures. Do not request repeated approval of those confirmed decisions.

**Evidence binding limitation:** the referenced final closure prompt was not attached to the latest message and was not found among the available attachments. Available earlier prompts are foundation approval preparation and owner-decision reconciliation; neither is silently substituted for the missing final prompt. Its exact approved scope, detailed selections, assignments and authorization conditions cannot yet be verified. Supplying the missing text is an evidence handoff, not a request to approve again. No earlier deferred decision or unresolved technical choice is automatically resolved by this confirmation.

Earlier statements below that joint approval has not been reported are historical as of this confirmation. Outstanding technical/detail evidence remains outstanding. **Closure/readiness assessment: PARTIAL — exact approved artifact unavailable. Application coding is explicitly prohibited during this execution; no Phase 1 start is authorized here.**

See the [latest recorded joint confirmation and readiness evidence](foundation-approval.md#latest-owner-confirmation--2026-11-28). Earlier pending-approval records below are retained as history; do not interpret them as a request for repeated owner approval.

- Reconciled **2026-11-28**. Phase 0.8 technical closure COMPLETE; no re-audit required.
- Richa final directions RECEIVED; Brijesh/joint approval PENDING; Phase 1 NOT READY / NOT AUTHORIZED.
- Latest [approval package](foundation-approval.md) and [14-item plan](phase-1-implementation-plan.md) supersede conflicting earlier proposals retained below.

## Mandatory before P1-01 (and the pure P1-12 parallel lane)

- [ ] Both owners review original URS v1.0 Draft and matching SHA-256 DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B. Permanent storage choice is deferred; actual same-source review is not waived or falsely recorded.
- [ ] Brijesh responds to the 15-item checklist; record actual scope/conditions/date/evidence, and both approve applicable new technical contract details. Richa direction is not approval of unspecified safeguards.
- [ ] Approve P1-01 non-authorizing member context and denial contract; reserve platform/client origins without implementing them.
- [ ] For parallel P1-12, approve simulated-only receipt, synthetic inputs/no network/no proof semantics and independent files. Agree shared namespace/interfaces before either package starts.
- [ ] Both developers confirm proposed implementer/reviewer for each package. No permanent implementer or reviewer assignment.
- [ ] Verify actual Codex/Antigravity instruction loading in the tool/session doing the task: root AGENTS.md, shared workflow, five ADRs, module/repository/test standards, latest directions and restrictions. File presence alone is insufficient; use the existing documented manual-reference fallback if needed.
- [ ] Obtain **explicit implementation authorization** for exact scope/criteria/exclusions. No user direction in this preparation prompt starts coding.

P1-01 retains no DB/auth/grant/frontend/service behavior; P1-12 additionally cannot turn simulated dispatch into activation, verification, recovery proof or token issuance. Those pure slices are compatible with ordinary member isolation under current ADR-004, subject to contract approval.

## Mandatory before database-dependent work

- [ ] Separately authorize owner recovery of only the isolated test-role password, preserving development/infrastructure names.
- [ ] Verify service/port/data directory/TLS and administrator identity before reset; interactive password entry only, no printed credentials or altered OS/HBA trust.
- [ ] Owner privately updates ignored profile; APPROVED stays no until required checks pass.
- [ ] Verify exact testing identity/TLS, role attributes, schema/database ownership, zero prohibited memberships, no other database ownership (including nonconnectable databases), PUBLIC/inherited CONNECT effects and denied connections elsewhere.
- [ ] Verify existing guards/no cached config/no redirect overrides; then authorized non-refreshing smoke test.
- [ ] Obtain separate exact migration/refresh verification approval and run relevant PostgreSQL constraints/race tests only against the verified test target.

**No PostgreSQL operation is performed in this task. APPROVED=no remains unchanged.** Detailed historical procedure below remains valid only where not conflicting with latest direction; a preparation checklist is never reset/connection permission.

## Mandatory before affected authentication/authorization

- [ ] Approve custom-role catalogue, delegation and revocation/lifecycle rules; choose role-combination/inheritance/deny semantics explicitly, not by an example/schema.
- [ ] Approve protected platform designation and full agency-management safeguards: explicit target/action, audit reads/writes, protected logs and sensitive data rules. No ordinary agency role can grant platform authority.
- [ ] Approve last-active-admin eligibility, coverage across role/permission/account/member changes, common-anchor transaction/lock strategy and concurrency cases.
- [ ] Apply an actually jointly approved controlled ADR-004 platform amendment before nonmember platform execution; ordinary member-only work must not silently authorize it.
- [ ] Approve real identity, invitation, acceptance/activation, session/recovery proof and closure/audit requirements before those runtime/persistence behaviors. Simulated dispatch is not identity proof.
- [ ] Resolve current API contract gaps for role management, acceptance/recovery and platform target operations through controlled review before transport implementation; retain 134 current proposals meanwhile.

Ordinary platform management is not subject to the historical temporary tenant-support grant/read-only default unless owners later explicitly choose that policy. Sensitive secret/biometric access, impersonation and infrastructure privileges are not inferred from full agency management.

## Mandatory before future client work

- [ ] Approve registered-client identity/linking/recovery and one-principal/multiple-authorized-agency semantics.
- [ ] Approve guest scope/proof/expiry/revocation, stable recipient/historical ownership and authorized-link provenance.
- [ ] Approve and separately apply the future ADR-004 client exception/source addendum. No membership or resource right from matching email/phone.
- [ ] Authorize the exact later M01/M02/M06 work; initial phase excludes client auth, guest grants, linking and gallery access without dropping requirements.

## Gates by affected work

| Category | Gate |
| --- | --- |
| Before any authorized pure coding | Applicable joint approval, actual same-source review, bounded scope, confirmed author/reviewer, agent loading and explicit implementation authorization |
| Before persistence | Verified isolated PG/profile/role/TLS/guard/smoke plus separately authorized schema/migration tests |
| Before authorization | Approved custom-role/platform/last-admin model and applicable ADR reconciliation |
| Before client functionality | Identity/grant/link/recipient/history rules and future ADR/source clarification |
| Before frontend | Approved Vue/API/browser/testing/tool dependencies; no unrelated frontend gate on pure backend logic |
| Before live delivery | Approved provider/ownership/region/proof/retry/language policy; no premature network dispatch |
| Before face evaluation | Q-10 clarification, Q-11 benchmark protocol/rights/licensing, applicable Q-12 privacy/consent/retention; neutral AWS/licensed-Python comparison before production choice |
| Before affected modules | Q-06/07/08/09/13/14/15/16/17 at earliest dependent contracts; no silent early assumptions |
| Before integration/release | Separately authorized commit/push/merge, actual hosted CI; applicable numerical NFRs, operational backup/restore/recovery and acceptance evidence |
| Residual / optional | Historical exposure assessment and retained quarantine; heuristic/race/link limits; safely capable native-link tests and needed custom-rule refinements |

Shared permanent URS storage is deferred, not replaced with a false shared-access claim. NFR/backup/retention values remain unapproved. Account closure preserves historical attribution; actual data handling cannot use unapproved retention/deletion assumptions.

## Authorization record

| Field | Status |
| --- | --- |
| Richa high-level directions | RECEIVED / SELECTED |
| Richa new technical safeguard/detail approval | PENDING |
| Brijesh directions/detail/assignment response | PENDING |
| Joint foundation approval | PENDING |
| Exact P1-01 / P1-12 scope, criteria and author/reviewer | PROPOSED; both developers must confirm |
| Actual same-source and agent-loading evidence | PENDING |
| Separate implementation authorization | NOT GRANTED |
| PostgreSQL private approval | no; unchanged |
| Phase 1 | NOT READY / NOT AUTHORIZED |

No boxes checked from document existence. Stop after reconciliation; await actual owner responses.

<details>
<summary>Earlier Phase 0.9 preparation — historical proposal, superseded where inconsistent with the latest Richa directions</summary>

# Pixera Phase 1 readiness checklist

- Prepared: **2026-11-28**. Status: **PENDING OWNER APPROVAL AND APPLICABLE LIVE CHECKS**.
- Phase 0.8 local technical correction verification is **COMPLETE**; do not request repeat approval of closed scanner findings.
- Foundation approval **PENDING**; Phase 1 **NOT READY / NOT AUTHORIZED**.
- This is a plan for the next consolidated readiness execution. No database, password, private-file, hosted or agent operation below was executed in this task.

Read [foundation approval](foundation-approval.md), [implementation plan](phase-1-implementation-plan.md), existing [testing strategy](../testing/testing-strategy.md) and [agent workflow](ai-agent-workflow.md).

## Owner evidence before the applicable task

- [ ] Jointly ratify original URS checksum/full 112 acceptance scope and controlled addendum governance; historical Richa directions need no repeated option selection.
- [ ] Nominate private shared-source store/custodian, authorize publication and record actual Richa/Brijesh access/checksum; never store credentials/private URLs in Git.
- [ ] Approve provisional standards, minimum member/onboarding/capability/privacy/audit policy and exact task scope, author/reviewer and criteria.
- [ ] Before transport implementation, approve the existing endpoint subset and controlled resolution of membership self-acceptance, recovery and support API gaps identified in the plan; preserve the current 134-operation inventory until an explicit contract change is authorized.
- [ ] Approve the proposed Q-05/ADR-004/source-link amendment and Q-04 support companion text, then separately authorize controlled application; alternatively record an explicit member-only fence excluding dependent client-resource and nonmember support work.
- [ ] Record which Q-03/Q-04/Q-05/Q-12/Q-18/Q-20 details remain pending, their owners and first affected milestone. No silent default values.
- [ ] Obtain Brijesh's actual allocation/package response; Richa's historical selections are not his approval.
- [ ] Authorize the exact first bounded task only after applicable checks below. Full Phase 1 is not implied by one pure-logic task.

## PostgreSQL: one future isolated verification execution

Current state is **previously provisioned isolated instance, restricted-role authentication unverified, forgotten test-role password requiring owner action**. Private PGSQL_TEST_APPROVED remains **no**. Do not reset credentials, connect, change permissions or run migrations under this checklist's preparation authority.

Approved legacy identifiers stay: PostgreSQL 17 testing instance, host 127.0.0.1, port 5433, root C:/Users/Admin/StorixTesting/pg17-5433, service postgresql-storix-testing-5433, administrator storix_test_admin, database storix_testing, test role storix_test_user. Reconfirm actual identity/version rather than assuming a service label proves it.

### Owner-operated password recovery — separately authorized, not executed

- [ ] Owner authorizes reset of **only storix_test_user on the isolated testing instance**. If administrator credentials are also unavailable, stop for approved administrator recovery; never weaken pg_hba.conf or touch development.
- [ ] Verify service executable, listening address/port and intended root/data ACLs before entering credentials. No secrets in command history, screenshots or reports.
- [ ] Use a clean owner-controlled client process; remove inherited libpq service, options, host/database/user and password overrides (including PGSERVICE/PGSERVICEFILE/PGOPTIONS/PGPASSWORD) from that process without printing values. Do not change machine-wide environment or private application configuration. Explicit connection identity and read-only checks remain required.
- [ ] In an owner-controlled interactive terminal, use the installed psql client and an explicit isolated connection; do not rely on PGHOST/PGPORT/service defaults:

~~~powershell
& 'C:\Program Files\PostgreSQL\17\bin\psql.exe' 'host=127.0.0.1 port=5433 dbname=postgres user=storix_test_admin sslmode=require' -X -W
~~~

- [ ] Before any reset, run only the existing read-only identity/TLS queries documented in testing-strategy.md. Confirm actual data_directory C:/Users/Admin/StorixTesting/pg17-5433/data, port 5433, administrator, expected version and encrypted current session. Unexpected identity: stop without changes.
- [ ] Only after identity confirmation, owner enters psql command **\password storix_test_user**, supplying the new test-only password interactively twice. Do not use a password literal in ALTER ROLE, CLI arguments, PGPASSWORD in shared logs or a committed file.
- [ ] Owner privately updates the ignored testing profile with that test-only value; approval stays no. This is separate future credential-change authorization, not a permission granted by Phase 0.9.

### Live restricted-role verification

- [ ] Check private profile ACLs (intended owner/SYSTEM/explicitly required identity only), Git exclusion, no cached app configuration and no inherited connection overrides. Do not print the profile.
- [ ] Confirm exact host/port/database/user and explicit TLS mode require. TLS require encrypts but does not by itself validate a certificate hostname/CA; approved certificate policy and live server identity remain separate checks.
- [ ] Connect as storix_test_user only to storix_testing using the same explicit isolated target and interactive/private credentials. Verify current_database/session_user/current_user, port and pg_stat_ssl for that backend.
- [ ] Verify LOGIN with no superuser, CREATEDB, CREATEROLE, replication or BYPASSRLS attributes; zero explicit role grants/memberships or privilege escalation paths.
- [ ] Verify the role owns **only storix_testing**, as required by the existing guard, including databases with datallowconn=false. No development/production ownership.
- [ ] Verify schema ownership/CREATE/USAGE grants match the approved testing design. Expected database-owner rights (including PostgreSQL's implicit pg_database_owner role) are not permission on another database; explicit privileged memberships remain prohibited.
- [ ] Inspect effective CONNECT via PUBLIC, direct ACLs, inherited roles and HBA. Prove the test role is denied every other connectable database, including maintenance/template/development databases; do not change the development instance. Record failed connection outcomes without exposing connection secrets.
- [ ] If privilege/ownership/HBA corrections are needed, stop and obtain exact isolated-instance permission approval. Do not bypass the guard to obtain green tests.
- [ ] Re-run default pure/bootstrap guard regressions; confirm URL/read/write/options, connect_via_database/connect_via_port/server_options and late connector overrides remain rejected before unsafe use.
- [ ] Review all live evidence. Only the authorized operator may set private approval=yes **after all required isolation checks pass**; any failure leaves no.
- [ ] Run only the non-refreshing PostgreSQL smoke profile/test documented in testing-strategy.md; confirm identity/TLS/guard behavior. No RefreshDatabase globally.
- [ ] Record smoke outcome separately from migrations. No migration/constraint/concurrency claim from a read-only smoke test.
- [ ] Obtain **separate exact migration-test approval** after verified target identity: review pending migrations/dry inspection, backup/rollback expectations and approved test-only refresh operations; run PG integration/constraints/concurrency only under that authority. No migrate:fresh/reset/drop from this preparation task.

Current credentials, identity/role isolation, smoke and migration tests remain **PENDING**. SQLite success does not establish PostgreSQL compatibility. Existing raw-PDO/custom connector/alternate harness limits remain documented; do not change guards or infrastructure names.

## Actual AI instruction-loading verification

For each developer's real tool/session, record tool/version, repository root, named reviewer, date and evidence reference without configuration secrets.

- [ ] **Codex:** open the actual repository root; require it to identify root AGENTS.md, shared workflow, all five ADRs, applicable installed Laravel/Pest skills and the pending approval gates. Check actual instruction/context loading, not a file-existence assertion.
- [ ] **Antigravity:** inspect its live rules/customizations and loaded root AGENTS.md; require the same source/ADR/standards explanation. Existing supported configuration is documented in ai-agent-workflow.md; do not invent another rules path or install integrations.
- [ ] Confirm current task authority overrides historical phase-stop prose only for the explicitly authorized scope; no business requirements inferred from empty URS.md.
- [ ] Confirm module/public-interface ownership, domain repositories/Eloquent, thin controllers, explicit tenant context, private-data handling, safe test isolation and task completion/diff rules are actually followed.
- [ ] Confirm dependency/commit/push/database restrictions and mandatory negative authorization/tenant tests.
- [ ] Verify existing Boost connection/tool availability in each real client and relevant skills; configured boost.json is not proof of a live connection. Do not reinstall/regenerate Boost or disclose MCP credentials.
- [ ] If loading fails, use the existing documented manual attach/reference fallback and demonstrate consumption before coding; record limitation rather than claiming automatic loading.

Current Codex documentation consumption is evidenced by this task; that is not certification of every future session or Brijesh's/Antigravity's actual setup.

## Hosted CI and frontend gates

- [ ] Hosted CI remains pending **separately authorized review/commit/push**. Confirm exact snapshot and existing six branch filters/pinned/read-only workflow; no PostgreSQL/private environment injected.
- [ ] After that authorization, observe actual hosted run and record jobs/results; local syntax checks are not hosted execution. Failure requires diagnosis, not weakened tests or guards.
- [ ] Before frontend implementation, jointly choose applicable Vue integration/version, routing/state/API client/form/UI/accessibility/i18n and test tooling, approving any dependencies. Preserve English/Gujarati/Hindi message scope without silently approving full UI translation.
- [ ] Backend-only pure work need not wait for unrelated frontend package choices. First-party session/deployment/CSRF assumptions still require review before browser auth integration.

## Final gate classification

| Gate | Classification / earliest required point |
| --- | --- |
| Joint baseline authority, source governance/access or explicit controlled fence, provisional standards and exact task authorization | **Mandatory before any Phase 1 implementation** |
| Verified isolated PG identity/TLS/role/ownership/denials/profile/guard/smoke and separately approved schema operations | **Mandatory before database-dependent implementation** |
| Q-03/Q-04 member lifecycle/last-admin/support; member session/proof/recovery; identity privacy/audit; Q-05 ADR/source reconciliation or explicit exclusion | **Mandatory before authentication or authorization implementation** |
| Approved Vue/tool/dependency/browser-security choices | **Mandatory before frontend implementation** |
| Q-06/07/08/09/11/13/14/15/16/17, Q-10/Q-12/Q-18 affected providers/privacy rules | **Mandatory before affected module implementation**, not every unrelated task |
| Actual hosted CI before relying on integration; numerical acceptance, browser/load, production private delivery, backup/restore/RPO/RTO and operational ownership | **Mandatory before integration or release**, earlier where design/data depends on them |
| Possible historical credential copies; scanner/OS/link/race limits | **Residual risk**; preserve restricted quarantine and assess evidence separately |
| Native symlink testing on capable host, custom-rule recognition only when needed, improved historical contract snapshots | **Optional improvement**, unless evidence establishes a concrete defect |

Historical exposure owner action: review who possessed/exported earlier archives and whether any known credentials were disclosed, document evidence and response owner, then separately authorize scope/rotation if warranted. Quarantine does not rule out old copies. Do not open the legacy archive, rotate credentials or APP_KEY as an audit side effect.

## Definition of readiness and final authorization record

Smallest proposed safe slice: [P1-01](phase-1-implementation-plan.md#recommended-first-bounded-coding-task), pure non-authorizing member-context/selection contract and unit tests, after joint scope/standards/Q-04 contract and explicit client-work fence. It has no database/provider/frontend dependency and must not be represented as production authorization. If owners prefer persistence first, clear the PostgreSQL and schema gates before P1-02/03.

| Authorization field | Value |
| --- | --- |
| Approved package/version/commit or reviewed file hashes | PENDING |
| Richa foundation/detail response, actual date/evidence | PENDING |
| Brijesh foundation/detail/allocation response, actual date/evidence | PENDING |
| Exact task ID, author/reviewer, sources, acceptance criteria and exclusions | PENDING |
| Remaining gate IDs, responsible owners and milestone fences | PENDING |
| Applicable technical readiness execution evidence | PENDING |
| Separate implementation authorization by actual owners | **NOT GRANTED** |
| Phase 1 readiness | **NOT READY / NOT AUTHORIZED** |

Do not tick any box from this document's existence. Record actual responses and evidence, update only authorized decision records, then begin only the exact separately authorized task. This preparation task ends with the approval package.

</details>

</details>

## Agency administration operational checkpoint — 2026-12-03

- [x] Owner approved settings, private logos, customizable multiple-role membership authorization and pending direct/invitation onboarding.
- [x] Original URS checksum matched; original source and accepted ADRs unchanged.
- [x] Existing ten registration/login checks passed as **owner-reported** manual evidence.
- [x] Private pg_dump backup with owner/SYSTEM-only ACL and archive-format verification.
- [x] Exact incremental migration and explicit existing initial-admin upgrade separately approved and executed; original account/studio/member/pivot fingerprints preserved.
- [x] Single local administration activation flag approved and enabled; no credential/APP_KEY/test-approval change.
- [ ] New authenticated owner browser acceptance; browser helper unavailable in this execution.
- [ ] Approved recipient-proof/activation workflow; local usable-secret CLI decision pending.
- [ ] Guarded PostgreSQL concurrency/constraint tests; APPROVED=no, no tests or test-service changes performed.
- [ ] Antigravity independent review and final acceptance.
- [ ] PHPStan configuration persistence and configured analysis before integration, still deferred.
- [ ] Applicable hosted CI, least-privilege/TLS deployment, recovery/backup restoration and release gates.

See [the implementation record](agency-administration.md) for exact results and manual acceptance steps. These gates do not reopen completed foundation audits.

## Employee onboarding and recovery source checkpoint — 2026-12-03

- [x] Existing 349/891 baseline independently executed; original local URS checksum matched.
- [x] Activation/invitation/recovery/verification/SMTP/Vue source and synthetic security coverage implemented.
- [x] Existing native broker, invitation model, simulation contract, tenant permissions and monochrome components reused.
- [x] Both test profiles force new lifecycle/proof/sending flags off; no private environment or PostgreSQL guard change.
- [x] Owner decision recorded: **Keep database schema unchanged**; no migration, new backup or live account mutation.
- [ ] Later separately authorized lifecycle schema application and target/recovery verification.
- [ ] Actual email-link proof-policy approval, provider/sender/credential arrangements and explicit external-sending authorization.
- [ ] Runtime activation, queue worker, SMTP connectivity/delivery and live lifecycle acceptance.
- [ ] Guarded PostgreSQL concurrency/constraint tests, independent Antigravity review and configured PHPStan before integration.

Manual browser acceptance is deferred by the owner, with no repeated acceptance report required for this source execution. [Detailed source and evidence](identity-runtime-activation.md#employee-onboarding-and-recovery-source-milestone--2026-12-03).

## P1-11 platform checkpoint — 2026-12-03

- [x] Owner-authorized platform source; local original URS checksum verified.
- [x] Distinct global identity/platform authority/agency context and twelve enforced capabilities.
- [x] Source-only migration, sealed interactive bootstrap, safe disabled login shell and opt-in isolated tests.
- [ ] Independent Antigravity review and shared-copy URS verification before integration.
- [ ] Explicit platform identity-proof policy and supported verified-email eligibility.
- [ ] Separately approved target/backup/migration/provisioning/activation execution.
- [ ] Guarded PostgreSQL constraints/concurrency, configured PHPStan and deferred browser acceptance.

No platform runtime activation, private environment edit or live account/schema change occurred. Additional administrator privilege/revocation/recovery workflows remain unavailable. [Runbook](platform-administration.md).

## Leads source delivery — 2026-12-07

Leads source includes protected browser routes, scoped API persistence, lifecycle, follow-ups, Board/Table, filters, details and shared forms. Source verification is recorded in the [Leads module record](leads-module.md). The owner selected source verification only after automatic approval review rejected the new sensitive backup scope. Local migration, activation, permission upgrades and authenticated operational/visual acceptance remain pending. Downstream Clients, Quotations and Bookings work remains outside this delivery.
