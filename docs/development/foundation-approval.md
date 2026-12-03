# Pixera final foundation approval and readiness record

## Approved PostgreSQL schema migration and local activation — 2026-12-03

Actual operational evidence: the owner answered **“Approve this migration only”** for the reviewed 127.0.0.1:5432 / storix / public migration, then **“Approve local activation only”** for only PIXERA_IDENTITY_RUNTIME_ENABLED=true and PIXERA_ALLOW_UNVERIFIED_LOCAL=true in the ignored .env. These approvals do not approve production use, testing-service changes, credential/TLS changes or the guarded PostgreSQL test suite.

The reviewed migration SHA256 445DEF0FF06B16BC9FEFA1C855153EB32B85CE6AF01906C5ED5AFE9D1EE68C73 was rechecked in the same process as the effective target and absence of table-name collisions. The exact migrate command for 2026_12_03_120000_create_agency_identity_tables.php completed with exit 0. Read-only postchecks confirm all seven tables, the migration-ledger entry, 23 PostgreSQL constraints and all three required composite tenant foreign keys. All seven new tables were empty after migration; no accounts or synthetic identities were created. No destructive command or rollback was executed.

Only the two approved non-secret private flags were changed. All other .env contents and its ACL were verified unchanged during the edit. Database target/credentials, APP_KEY and .env.testing.pgsql are unchanged; private profiles remain ignored by Git and PGSQL_TEST_APPROVED=no remains intact. Runtime is now enabled for local usage, and the local-only unverified-email policy remains ineffective outside APP_ENV=local. Seven versioned API routes are registered. Both PHPUnit profiles force the new flags false so the standard isolated suites cannot inherit this live activation.

Herd's effective PHP is 8.4.28 (also confirmed by its HTTP header); a credential-free file-based herd php probe confirms PDO pgsql availability. CLI verification uses PHP 8.5.13. The earlier inline herd php -r probe failed due to command-wrapper quoting; the file-based probe succeeded without changing Herd. Browser automation still cannot start its helper (invalid-directory error); no visual/browser acceptance or native PostgreSQL registration/login flow is claimed. The configured development role remains privileged and its connection lacks TLS; this is an acknowledged local arrangement, not a production-ready credential/TLS policy. Test service remains stopped/unmodified and PostgreSQL isolation/concurrency tests remain pending.

The pre-approval source-only statements below are retained as historical checkpoints and are superseded only by these explicitly approved schema/flag operations. Full runtime acceptance, Antigravity independent review, configured PHPStan and remaining Phase 1 work stay open. The owner may now open /register and perform the documented real local registration → login → explicit selection → dashboard → logout acceptance flow; synthetic-test/account writes were not performed by this execution.

## Consolidated registration/login milestone — owner amendment, 2026-12-03

Authority: the current “CONSOLIDATED FULL-STACK REGISTRATION, AUTHENTICATION AND DASHBOARD IMPLEMENTATION” instruction and its supplied completion explicitly authorize actual source implementation. The owner reassigns all P1-01 through P1-14 implementation ownership to **Richa**, including the canonical MembershipAccess contract and persistence. Subsequent independent review is assigned to **Antigravity**; its completion is not claimed. No Brijesh handoff is now an implementation prerequisite. Historical allocations/decisions below remain evidence of their earlier scope and are superseded only where this amendment expressly changes them.

**Q-03 amendment:** public agency self-registration is authorized for this workflow, superseding invitation/Super-Admin-led creation or approval as its prerequisite. Registration atomically creates a new global user, agency, active membership, customizable initial administrator role, supported permission assignments and onboarding audit event. Existing identities are not merged or linked by matching contact details. Registration never logs the user in or selects the new agency automatically. Email ownership is not established by registration.

**Local-only email exception:** login with an unverified identity requires BOTH APP_ENV=local and explicit PIXERA_ALLOW_UNVERIFIED_LOCAL=true. The flag defaults false and is ineffective in all other environments. Email verification status stays null. Production email verification/delivery remains unimplemented and is not bypassed. The permanent monochrome theme and explicit agency-selection/security rules remain mandatory.

Authoritative original URS v1.0 Draft SHA256 was recalculated from its recorded private local source and matches DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B. The source is unchanged and was not copied into Git. This verifies this local source only, not another workstation's independent calculation; previous task-specific deferrals are not extended.

Source milestone: canonical contract and Eloquent implementation; UUID agencies/memberships/custom roles with composite tenant-aware constraints; an application-supported permission catalog (currently dashboard.view only); atomic registration/audit; Laravel-native credential verification, Sanctum cookie sessions, CSRF, rotation/logout, fresh membership checks and permission-gated dashboard; seven versioned operations; same-repository registration/login/selection/dashboard views and cookie/CSRF API client. Native email lookup/uniqueness behavior is preserved without new case normalization. Registration uses native hashing and a minimum 12-character / maximum 72-byte password; sign-in retains its existing non-complexity rules. Roles are database rows, not a fixed role enum. No member/role removal or deactivation mutation endpoint is exposed; future mutation implementation must enforce transactional last-eligible-Admin protection.

**Operational gate:** identity.runtime_enabled defaults false and is controlled by PIXERA_IDENTITY_RUNTIME_ENABLED. Identity APIs and protected dashboard runtime routes are not registered until explicit activation; public /, /login and /register shells remain stateless and make no API requests while disabled. Configured first-party API routes use the Laravel web cookie/session/CSRF middleware and auth:sanctum with Sanctum AuthenticateSession, not browser bearer credentials. Activating a missing schema is not authorized by source completion.

Read-only development inspection found PostgreSQL 17.4, database storix on 127.0.0.1:5432, existing users table, a superuser application connection and no TLS on that connection. No development data or schema was written. Isolated postgresql-storix-testing-5433 is stopped. Private testing-profile values and credentials are not published. PGSQL_TEST_APPROVED=no remains unchanged; test identity/TLS/privileges and PostgreSQL constraint/concurrency evidence remain unverified. Before any persistent migration/write, obtain approval for the exact target and reviewed migration; review a restricted runtime role/TLS arrangement. Do not start/modify services or reset credentials automatically.

The new migration 2026_12_03_120000_create_agency_identity_tables.php creates seven tables: agencies, agency_memberships, agency_roles, permissions, agency_role_permissions, agency_membership_roles and identity_audit_events, with indexes, uniqueness and scoped foreign keys referencing existing users. It changes no existing users data and creates no accounts at migration time. Its down method is destructive and requires separate approval before any use on populated/shared data. Exact proposed command after target/safety approval: php artisan migrate --database=pgsql --path=database/migrations/2026_12_03_120000_create_agency_identity_tables.php --no-interaction. This command has NOT been executed on PostgreSQL.

Current independent verification evidence: all-source isolated SQLite suite 298 tests / 644 assertions, frontend Node suite 34 tests and production Vite build pass. This is source/SQLite verification, not PostgreSQL or browser acceptance. PHPStan remains deferred without configuration recovery. Antigravity review, PostgreSQL operational approval/verification, schema application and actual browser acceptance remain pending. P1-06 invitations, broad role lifecycle/last-Admin mutations, full audit/retention/support/platform management, simulated delivery and hosted integration/release work are outside this login milestone, despite Richa's ownership of all 14 tasks. No commit, push, merge or source-export regeneration is authorized.

## P1-07 focused Codex security review and corrections — 2026-12-03

**Review provenance:** fresh source inspection and regression execution by Codex in this conversation. This is not evidence that Antigravity or Brijesh independently reviewed the implementation, and it does not complete their cross-review or final acceptance. The request names Antigravity; no Antigravity session or signed independent handoff was available to this execution.

**Repository evidence:** branch richa; HEAD 277c27f, “Implement Pixera Vue frontend and monochrome design system”. Git show confirms that commit actually includes the frontend, monochrome theme and bounded P1-07 source/tests. The index and working tree were clean at entry. The historical Tailwind skill deletion is already in HEAD and remains untouched. No history/index/branch mutation was performed.

Inspected the existing User serialization implementation and tests; P1-01 DTOs/selector and tests; SignInInput; MemberSessionDecision; both P1-07 enums; ResolveMemberSessionContext and all associated tests. The following confirmed defects were reproduced with synthetic inputs before correction:

| ID | Severity | Evidence before correction | Correction and regression |
| --- | --- | --- | --- |
| P107-R01 | Low | The ordinary debug-view test did not check email in var_export; adding that assertion reproduced disclosure of the synthetic email. Password export protection already passed. No actual credential values were used. | SignInInput now wraps email as well as password in SensitiveParameterValue. Explicit email/password accessors retain exact values. Existing JSON/debug/serialization assertions are preserved and var_export now checks both fields. |
| P107-R02 | Low | Seven unauthenticated factory calls accepted failures that require an identity/context, and invalid(7, MissingPrincipal) accepted contradictory state. Eight regression cases failed. These combinations did not grant or retain tenant context. | Public factories enforce explicit permitted failure sets and reject contradictions with a generic InvalidArgumentException. New MemberSessionDecisionTest covers rejected combinations, supported combinations and nonpositive principals. |

The pre-correction focused reproduction run had 48 tests: 39 passed, nine failed, exit 1. No old test was removed or weakened. Added 23 decision-factory cases and one binary-password preservation case, plus one assertion strengthening the existing debug test. After correction, all P1-07 tests pass: 83 tests / 225 assertions, exit 0. This is 24 additional cases above the prior 59-test baseline, with both prior defects demonstrated failing before correction.

Full local evidence: syntax checks pass for all four added/changed PHP files; P1-01 104 tests / 120 assertions; P1-02 12 / 39; full isolated SQLite suite 249 / 455 (previously 225 / 396). Pint check-only, Composer strict validation, platform requirements, locked Composer advisory audit (zero advisories) and git diff --check pass, all exit 0. Frontend and build inputs are unchanged, so their checks were not rerun. Configured PHPStan remains deferred because phpstan.neon is absent; no recovery, replacement or bypass was attempted.

No additional confirmed selector, context-retention or default User-serialization defect was found in this scoped review. P1-01/P1-02 and ResolveMemberSessionContext were not changed. Supplied identity without explicit selection remains identity-only and yields no tenant context; selection/revalidation preserves exact references and rejects foreign, inactive, malformed, duplicate/ambiguous, changed or revoked evidence. The active flag still represents combined agency/membership eligibility; this pure slice cannot independently establish those persistence facts or snapshot freshness. Decision factories and DTOs are not authentication/resource-authorization boundaries and must not be trusted as authority merely because an object exists.

**MembershipAccess:** no canonical interface or authorized local handoff is present. No competing interface, fake production adapter, repository, binding or membership consumer was created. Next bounded coding step after Brijesh's interface handoff: implement the P1-07 consumer using the canonical interface and synthetic doubles, including fresh-query and failure/invalid-result tests. Runtime credential verification, sessions, CSRF/logout, membership persistence and PostgreSQL verification remain separately gated. No frontend login integration is authorized against nonexistent endpoints.

**Limitations and preservation:** ordinary JSON/print_r/var_dump/var_export redaction is tested; explicit accessors intentionally reveal supplied values to the eventual verifier. This is not protection against deliberate reflection, memory inspection, explicit extraction or logging accessor results. No runtime session/credential/PostgreSQL verification or final acceptance is claimed. Existing URS/ADRs, frontend/monochrome theme, dependencies, private profiles, PostgreSQL APPROVED=no and task-specific checksum deferral are preserved. No database connection, migration, account creation, private-environment edit, staging, commit, push or merge occurred.

## P1-07 bounded implementation approval — 2026-12-03

Owner-reported evidence: the attached “PIXERA — RICHA — P1-07 AUTHENTICATION IMPLEMENTATION” instruction reports joint Richa/Brijesh approval of the canonical MembershipAccess contract, the ten-step identity-first workflow and all twelve listed security decisions. Record this reported joint approval without fabricating signatures or independent checksum verification. This supersedes the earlier unresolved-contract disposition below for the expressly approved independent slice; the earlier entry is retained as historical evidence.

Brijesh owns `App\Modules\IdentityAndOrganizations\Contracts\MembershipAccess::candidatesForPrincipal(int $principalReference): array` and its implementation, returning a complete current `list<MemberCandidate>`. Its `active` field means both membership and agency are eligible. Query/integrity failures throw; duplicates/foreign/ambiguous evidence must not be discarded. Richa owns the authentication consumer. The interface is absent locally, so this execution creates no competing interface, provider binding or runtime query consumer.

Approved workflow: native Laravel credential verification → identity-only first-party session → trusted membership retrieval → explicit agency selection → principal/membership/agency consistency → selected context → separately authorized tenant operations and fresh revalidation → removal of stale/revoked context → session invalidation and CSRF regeneration at logout. No implicit selection, tenant authority from identity alone, browser bearer storage or custom tokens is authorized.

Delegated bounded implementation inventory: SignInInput; MemberSessionDecision; MemberSessionState; MemberAuthenticationFailure; ResolveMemberSessionContext; and their two pure Pest test files under M01. These validate supplied input/evidence only. SignInInput preserves email/password values, uses Laravel RFC email validation without DNS/network lookup, rejects unexpected raw types and empty passwords, redacts ordinary JSON/debug representations, wraps password material in PHP SensitiveParameterValue and forbids PHP serialization. Password complexity and identity normalization are not introduced.

ResolveMemberSessionContext reuses P1-01, never queries persistence or touches sessions, and returns non-authorizing unauthenticated/identity-only/selected/invalid-context decisions. Passing a previous context requests revalidation, so principal, agency and membership references must match fresh supplied evidence. A deliberate new agency selection uses no previous context. Every rejected decision has a null context; identity-only does not inspect or grant membership authority. No pure decision proves evidence provenance/freshness or actual authentication. Internal classifications are not HTTP responses; incorrect-credential/query-failure handling awaits native verification and the canonical query consumer.

The P1-07-only independent URS checksum comparison remains DEFERRED until before Phase 1 integration into development. Runtime credential verification/session persistence, rotation, CSRF/logout orchestration and database-backed membership checks remain gated by the canonical contract handoff, P1-03/P1-04 and applicable PostgreSQL verification. PostgreSQL APPROVED=no, PHPStan recovery deferral and P1-09 transport ownership remain unchanged. No frontend connection, authentication route or fake runtime repository is authorized by this bounded slice. Brijesh remains independent reviewer; implementation does not constitute cross-review or final acceptance.

Local bounded-slice verification (2026-12-03): seven new PHP files pass syntax validation; focused P1-07 tests 59/166 assertions; P1-01 regression 104/120; P1-02 regression 12/39; full isolated SQLite suite 225/396. All executed test exits are 0. Pint check-only, Composer strict validation, platform requirements, locked advisory audit (zero advisories) and git diff --check pass with exit 0. No PHPStan configuration is available; configured analysis remains deferred and was not recovered or bypassed. Frontend inputs are unchanged, so frontend gates were not repeated. This evidence verifies pure decisions/input protection, not runtime credential verification, session/CSRF/logout operation or PostgreSQL authentication. Independent Brijesh cross-review and final acceptance remain pending.

## P1-07-specific entry exception and current dependency evidence — 2026-11-30

Evidence: the current conversation instruction “P1-07 SPECIFIC ENTRY EXCEPTION” explicitly reports Richa and Brijesh approving controlled deferral of independent URS checksum verification for P1-07 only. Record this as owner-reported joint exception evidence, not completed verification or a directly collected Brijesh checksum. The previously supplied P1-07 actual-implementation request authorizes only documented work whose other prerequisites are satisfied.

| Item | Approved scope / actual evidence |
| --- | --- |
| Task / owner / branch | P1-07 — Agency Member Authentication and Session Security; M01; Richa implements on richa; Brijesh independently reviews |
| Independent URS checksum comparison | DEFERRED for P1-07 only |
| Mandatory deadline | Before Phase 1 integration into development |
| Extension | No automatic application to subsequent tasks; P1-01/P1-02 exceptions retain their own scope |
| Original source | URS remains unchanged; no independent matching checksum is claimed |
| Other prerequisites | Remain binding; this exception approves no new credential, session, proof, runtime membership or failure contract |
| P1-01/P1-02 | Existing implementations and tests preserved; no independent acceptance or completed cross-review inferred |
| PHPStan | Configuration persistence UNRESOLVED — DEFERRED; final configured analysis required before integration; previous P1-01 passing execution does not cover future changes |

Actual root is D:/Technest web solution/Pixera; repository technestwebsolution/Pixera; branch richa. Current M01 application files are the P1-01 MemberContext/MemberCandidate/SelectMemberContext contract plus existing global User compatibility/serialization work from P1-02. No P1-03 membership model/persistence, tenant-aware membership repository or P1-07 authentication/session contract implementation is present. This records local evidence only, not Brijesh's implementation status in another checkout or branch.

The plan's P1-07 rows require P1-02/P1-03 and an approved session/proof policy for runtime member login/logout/own identity, CSRF, session lifecycle and safe failures. API-001 names email/password and bounded login failures, but does not establish a pure credential-validation/failure interface or a session-context consistency input/output/rejection contract. Numerical session/rate limits remain proposed. No existing agreed non-database P1-07 handoff was found in the reviewed source, architecture, decision and approval records.

Current disposition: the checksum gate is resolved by the scoped deferral. A meaningful pure slice is not yet established because its approved behavioral contract is absent; candidate DTO/validation/session areas in the supplied prompt expressly do not authorize inventing contracts. Do not create placeholder classes or duplicate P1-01 to manufacture progress. The smallest remaining handoff is the existing approved contract for one independently meaningful pure slice: its supplied evidence/input shape, deterministic output/rejection semantics and acceptance cases. No additional general owner approval, full foundation planning or completion of unrelated modules is requested.

P1-03/trusted membership persistence and verified test infrastructure gate runtime integration only; they are not imposed as universal prerequisites for a separately defined pure slice. P1-04/05/06/12 dependencies apply only where an implemented workflow actually uses them; none is fabricated as completed. Recovery/invitation proof and live delivery remain separate gated work. No source code, tests, routes, providers, runtime sessions/tokens or persistence are implemented in this exception-recording execution.

PostgreSQL APPROVED=no, private environments, dependencies, original URS/ADRs, existing P1-01/P1-02 work and the unstaged phpstan.neon deletion remain preserved. No Windows troubleshooting, analyzer recovery, bypass, migration, commit, push or merge is authorized by this record. Documentation-only preservation/whitespace checks apply; application tests/static-analysis results are not claimed as newly executed.


## P1-02-specific entry exception and bounded implementation — 2026-11-28

Evidence: the current conversation instruction “P1-02 SPECIFIC ENTRY EXCEPTION” explicitly reports both Richa and Brijesh approving a controlled independent URS checksum-verification deferral for P1-02 only. Richa's previously supplied P1-02 actual-implementation prompt remains the coding authorization. No repeated foundation or general owner approval is required.

| Item | Scope and actual disposition |
| --- | --- |
| Work / branch | P1-02 — Global Identity Compatibility and Safe Serialization; richa; Richa implements, Brijesh independently reviews |
| Independent URS checksum verification | DEFERRED for P1-02 only; not completed or represented as Brijesh's independently observed result |
| Mandatory deadline | Before Phase 1 integration into the development branch |
| Extension | Does not automatically apply to subsequent work items |
| Original source | URS v1.0 Draft remains unchanged; authoritative local SHA256 DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B |
| P1-01 disposition retained | Implementation COMPLETE; successful PHPStan execution PASSED, zero errors/exit 0; configuration persistence UNRESOLVED — DEFERRED; independent cross-review PENDING; final acceptance PENDING |
| Static analysis for P1-02 | DEFERRED — FINAL CONFIGURED STATIC ANALYSIS OUTSTANDING; no recovery, setting changes or false passing result; restore persistence and run configured analysis before integration |

The P1-02 plan defines User compatibility, explicit own-account fields and safe serialization, with PostgreSQL required before schema work; it supplies no exact P1-02 file inventory. The independently executable non-database subset is limited to app/Models/User.php and tests/Feature/Modules/IdentityAndOrganizations/UserSerializationTest.php. This governance update records the exception. Existing P1-01 implementation satisfies the contract dependency for this subset; it is not marked independently accepted. No documented dependency requires inventing a completed P1-01 cross-review.

Implementation uses Laravel's installed Visible attribute to allow only existing id, name, email, email_verified_at, created_at and updated_at model fields. Existing hidden credentials, fillable fields, authentication interfaces/getters, password/date casts, factory and global user identity remain compatible. No new schema, identity fields, proof/recovery rules, memberships, roles, current agency, API routes/resources or authentication flow is added. NFR-002/008/011 and URS §3 remain the traceability sources.

Covered serialization is the default Eloquent attributes/array/JSON/collection surface on an authorized identity representation. It is not authorization to disclose any user's identity, does not prove API/log safety, and does not secure native PHP serialization, raw attributes or deliberate trusted-code visibility overrides. Private API representation/wiring and identity-proof/recovery/closure policy remain gated before affected implementation; no retention period or sensitive-data policy is invented. These restrictions do not block testing the existing model contract without persistence.

Available P1-02 verification executed on 2026-11-28: focused test command `php vendor/bin/pest --configuration=phpunit.xml tests/Feature/Modules/IdentityAndOrganizations/UserSerializationTest.php --compact` passed 12 tests/39 assertions, exit 0. P1-01 regression command passed 104 tests/120 assertions; full default SQLite suite passed 165 tests/222 assertions. Both edited PHP files passed syntax checks, full Pint check-only passed, Composer strict validation/platform checks passed, and the current locked advisory audit reported zero known advisories; all exit 0. New tests first demonstrated seven serialization-path failures before the allow-list change, then passed after correction. No private data was used.

Implementation disposition: bounded non-database compatibility/serialization work COMPLETE; configured static analysis DEFERRED — FINAL CONFIGURED STATIC ANALYSIS OUTSTANDING. P1-01 and P1-02 independent cross-reviews and final acceptance remain PENDING. Before Phase 1 integration into development, complete the independent URS checksum comparison and restore stable analyzer configuration plus final configured analysis. Database-dependent schema/persistence and separately assigned authentication/API/proof work remain gated at their applicable task boundaries. Brijesh reviews the two PHP files, the exact six-field default serialization boundary and retained credential/factory compatibility; this is not runtime authorization or complete product-security verification.
Tests use unsaved synthetic identities/factory make(), with a before-execution guard that throws on SQL. No schema or live database work is authorized. No P1-03/07/08/09/12 scope is implemented. Existing developer work, private profiles, PostgreSQL APPROVED=no and the unstaged phpstan.neon deletion remain preserved. No commit, push or merge is authorized.


Recorded **2026-11-28**, branch **richa**. **PHASE 0.9 — TECHNICALLY READY, SPECIFIC APPROVAL EVIDENCE PENDING**.

## Final joint approval evidence

The previously missing final prompt is now available: “Final Joint Approval Recording, Foundation Closure and Implementation Readiness”, supplied as a chat attachment. Its SHA-256 is **D01A86EC4C31A29825958038E6EC16E6A1F6A046466894D16D2C79CD408656A6**. This resolves the prior missing-artifact limitation; the older record below is historical.

Richa explicitly reports Brijesh's approval of the consolidated 15-item checklist. The earlier additional instruction confirms both owners approve the permitted foundation-closure execution. Record the directions, scoped safeguards, proposed work allocation and bounded P1-01/pure P1-12 plan as **OWNER-REPORTED JOINT APPROVAL**. Do not repeat the answered questionnaire. This is not a directly collected Brijesh statement/signature, his independently observed source checksum, an invented approval timestamp, or authorization to code.

| Evidence category | Current disposition |
| --- | --- |
| Richa directions | Explicitly selected in the prior instructions; preserved |
| Brijesh checklist approval | Reported by Richa in the final attached prompt; all 15 checklist items covered |
| Joint foundation governance | Owner-reported acceptance of the bounded direction/standards/gates baseline; subject to the explicit evidence and affected-work fences below |
| Direct Brijesh approval artifact or checksum result | Not supplied; no signature/date/digest attributed to him |
| New detailed algorithms/schema/retention/provider choices | Not approved merely by checklist approval |
| Technical foundation | Phase 0.8 technical closure preserved; fresh applicable local quality gates pass |
| Coding authorization | **NOT RECEIVED**; this execution explicitly prohibits coding |

## Authoritative source and same-source evidence

Original URS **v1.0 Draft**, undated/unsigned, 17,144 bytes. Recalculated SHA-256 matches the authoritative record: **DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B**. All **100 functional + 12 non-functional requirement texts** match traceability. Original URS and repository placeholder are unchanged; no private source is published/copied into Git.

Same-source review/checksum is **OWNER-REPORTED APPROVED** under checklist item 1. This accepts the report without claiming independent verification of Brijesh's actual source bytes. The still-missing corroborating artifact is a scoped record of the version/digest he actually reviewed (or an authorized matching-byte handoff with verification result); no repeated direction approval is required. Permanent shared storage remains deferred. Keep that evidence gap visible at the existing same-source Ready gate.

## Decisions and architecture disposition

Eleven selected IDs Q-01/02/03/04/05/10/12/18/19/20/21 now carry owner-reported joint acceptance of their stated direction. Q-06/07/08/09/11/13/14/15/16/17 remain **DEFERRED — NOT APPROVED**. All 112 requirements, nine conditional modules, 134 API operations/owners and 21 decision IDs remain intact.

Checklist approval supports the stated tenant-defined agency roles, application-supported permissions, membership/tenant scope, auditable changes, deny-by-default, no escalation/platform authority/cross-tenant assignment; full explicitly authorized, target-agency audited platform reads/writes without global tenant-guard disabling; and last-active-Admin continuity across membership/account/role/permission changes and concurrency. It does not select role cardinality/union/deny/inheritance algorithms, tables/keys, exact delegation catalogue, audit-failure policy or sensitive-data access categories. A common agency locking strategy remains a technical proposal before affected persistence, not implemented evidence. No emergency bypass is invented.

| Source / affected work | Current approval boundary |
| --- | --- |
| ADR-004 ordinary member-only context | Compatible; no amendment needed for non-authorizing P1-01 |
| ADR-004 nonmember platform administration | Full management direction accepted as reported; exact proposed amendment/application not specifically ratified. Keep accepted ADR unchanged and fence P1-11/nonmember execution until exact wording and controlled application are approved |
| Future registered clients/guests/authorized gallery links | Preserved full scope, deferred from initial auth; exact proof/link/recipient/permission/source-link and ADR extension remain pending before affected work |
| Q-10 / ADR-005 | Neutral AWS/licensed-self-hosted-Python benchmarking direction accepted as reported; exact controlled URS Python clarification/versioned application remains pending. ADR-005 already fits and stays unchanged |
| Controlled addendum v1.0 | Existing history/bytes retained. Approval of the direction is not ratification of every older sentence or authorization to apply unreviewed amendment text |
| Q-12/Q-18/Q-19/Q-20 | Minimum data, authorized access, historical ownership, simulated delivery and explicit integration ownership retained; no invented proof rules, retention periods, numerical targets, production provider, backup or recovery evidence |

No unrelated future amendment/provider decision blocks pure member-context or simulated-delivery unit work.

## Fifteen-item checklist disposition

All rows are **Brijesh APPROVED AS REPORTED BY RICHA**, with Richa's confirmed direction. No directly collected response/date/conditions are fabricated. Detailed fences above still apply.

| Item | Recorded approved scope |
| --- | --- |
| 1 | Same authoritative URS version/checksum review; actual independent result not supplied |
| 2 | Full 112 requirements, controlled phases |
| 3 | Super Admin agency creation/approval; Agency Admin employee creation/invitation |
| 4 | Tenant-customizable application-supported roles and permissions |
| 5 | Full explicitly authorized and audited platform agency management |
| 6 | Last-active-Admin continuity, including eligibility-changing operations |
| 7 | Agency-member-only initial authentication |
| 8 | Future registered-client and secure guest capabilities retained |
| 9 | Minimum identity data, restricted access, historical attribution |
| 10 | Explicit integration ownership; simulated invitation/recovery delivery |
| 11 | Provider-neutral AWS/licensed-Python benchmark before production choice |
| 12 | Both developers implement disjoint dependency-safe packages and cross-review |
| 13 | Existing six-Richa/eight-Brijesh allocation; reciprocal review |
| 14 | Bounded P1-01 and independently executable pure P1-12 plan |
| 15 | Applicable development standards, stated safeguards and affected-work gates |

## Allocation and bounded readiness

Richa implements **P1-01/02/07/08/09/13**; Brijesh implements **P1-03/04/05/06/10/11/12/14**. Each reviews the other's packages. Brijesh acceptance is owner-reported; Richa's earlier joint-confirmation instruction supplies reported both-owner agreement. No repeat assignment confirmation is needed for this unchanged allocation. Task count is six/eight, not an effort estimate. No permanent author/reviewer roles; no master/feature duties invented.

Exact task specifications and disjoint candidate file names are in the [implementation plan](phase-1-implementation-plan.md#exact-p1-01-task-specification). The remaining developer handoff is narrow: freeze those names, ID input representation, denial outcomes and simulated-only request/receipt shape before parallel edits. It is not another business questionnaire or foundation phase. These newly specified low-level contracts have not been evidenced as reviewed by both developers.

P1-01: direction/scope/allocation owner-reported accepted; current Codex instructions actively read/applied; local gates pass. Pure scope needs no PostgreSQL. Same-source corroboration and contract handoff remain tracked, then **explicit coding authorization** is still required.

Pure P1-12: same direction/allocation/technical gate position; no dependency on P1-01 implementation. Brijesh's actual implementation-agent loading must be checked in his session; this Codex session cannot certify it. Shared handoff, source evidence and separate coding authorization remain.

## Actual agent instruction evidence

Root AGENTS.md text was supplied in the conversation context; this proves instruction text is present in this session, not that automatic filesystem discovery was tested. AGENTS.md, CLAUDE.md, the maintained Boost guideline input, shared workflow, five ADRs, module/repository/coding/test/quality/collaboration and Ready/Done guidance were also manually read. Application of those rules is evidenced by documentation-only edits, current richa branch, preserved work, isolated SQLite checks, no generic abstraction/scaffold, no dependency changes and no Git publication.

No Boost MCP tools are exposed in this session; installed files/configuration do not prove connectivity. Current Codex loading is verified through supplied text plus manual reading/application. Automatic on-disk discovery and other sessions are not claimed. Antigravity loading is **NOT VERIFIED**. Each developer verifies the actual tool/session used before implementation; an unused agent is not a universal coding prerequisite.

Independent Antigravity verification prompt (read-only):

> Open the Pixera repository root. Without editing files, installing tools, touching a database or performing Git writes, report which instructions were automatically loaded and which you manually read. Read AGENTS.md, CLAUDE.md, .ai/guidelines/storix.md, the shared AI workflow, five ADRs, module/repository/coding/testing/quality/Ready-Done/collaboration guidance and the current foundation approval record. Explain module ownership, API-first design, meaningful domain repositories, deny-by-default tenant context, SQLite isolation, PostgreSQL approval=no, dependency restrictions and richa/brijesh branch/review rules. Identify P1-01/P1-12 allowed files and exclusions. Inspect available Boost tools without exposing MCP configuration; distinguish presence from connectivity. If automatic discovery fails, manually attach/read the shared instructions and report that fallback. Do not claim Codex evidence as your own. Return evidence and blockers; do not code.

## Fresh technical readiness results

Executed 2026-11-28 with the installed dependencies; no installation or formatter write mode.

| Gate | Actual result |
| --- | --- |
| Composer validate --strict | PASS, exit 0 |
| Composer check-platform-reqs | PASS, exit 0; PHP 8.5.13 |
| Installed versus locked metadata | 136/136 versions and source/dist references match; zero extras |
| SQLite Pest, explicit phpunit.xml | PASS, 49 tests / 63 assertions, exit 0 |
| PHPStan configured level 5 | PASS, zero errors, exit 0 |
| Pint --test | PASS, exit 0 |
| Composer audit --locked --no-interaction | PASS, zero known advisories, exit 0 |
| Documentation / preservation / whitespace | Final results recorded in the readiness checklist |

Initial sandbox attempts could not read the test autoloader/PHPStan configuration; Composer audit DNS was unavailable there. Authorized retries outside the sandbox passed. Laravel-booting commands used child-process testing/sqlite/:memory:/empty DB_URL/array session-cache-mail/sync queue, PG approval=no and a private ephemeral process-only APP_KEY. No shared caches/private environments or deployed APP_KEY were changed. Existing providers and cached-config state were checked first; no PostgreSQL tests/connections/migrations ran. The full 330-case scanner audit was not repeated.

## Deferred infrastructure, module and release gates

PostgreSQL private profile remains ignored, byte-unchanged and **APPROVED=no**. Test-role password/authentication, TLS/identity/privilege/ownership/membership/cross-database checks, smoke and separately authorized migration verification remain required before database-dependent implementation. Hosted CI awaits authorized publication/execution. Frontend choices gate frontend work; privacy/provider/benchmark and ten deferred business decisions gate their earliest affected work. Numerical NFR and backup/recovery/restore/release evidence remain unapproved/unexecuted as applicable. Historical credential exposure remains a residual risk, not ruled out.

**Foundation direction approval: owner-reported joint acceptance recorded. Technical foundation: applicable local checks pass. Bounded task planning: complete, with specific evidence/handoff items retained. Application coding: NOT AUTHORIZED / NOT STARTED. Database-dependent and future-module implementation: not ready by implication.**


<details>
<summary>Earlier approval and reconciliation records — preserved history; latest owner-reported approval and affected-work fences above govern</summary>

# Pixera foundation approval — Richa direction reconciliation

## Latest owner confirmation — 2026-11-28

**Joint owner approval REPORTED AND RECORDED.** The user explicitly confirms that Richa and Brijesh approved the referenced Phase 0.9 final foundation closure and implementation-readiness prompt, and authorizes its permitted activities. This is reported joint-owner evidence supplied in this chat, not independently collected signatures. Do not request repeated approval of those confirmed decisions.

**Evidence binding limitation:** the referenced final closure prompt was not attached to the latest message and was not found among the available attachments. Available earlier prompts are foundation approval preparation and owner-decision reconciliation; neither is silently substituted for the missing final prompt. Its exact approved scope, detailed selections, assignments and authorization conditions cannot yet be verified. Supplying the missing text is an evidence handoff, not a request to approve again. No earlier deferred decision or unresolved technical choice is automatically resolved by this confirmation.

Earlier statements below that joint approval has not been reported are historical as of this confirmation. Outstanding technical/detail evidence remains outstanding. **Closure/readiness assessment: PARTIAL — exact approved artifact unavailable. Application coding is explicitly prohibited during this execution; no Phase 1 start is authorized here.**

### Applicable readiness evidence from this execution

| Check | Actual result / remaining scope |
| --- | --- |
| Branch and developer work | richa; existing dirty tree captured and preserved |
| Approval | Reported joint approval recorded from the latest user instruction; no invented signatures or per-item responses |
| Approved final prompt | NOT AVAILABLE; exact artifact/scope binding remains missing evidence |
| Runtime and dependencies | PHP 8.5.13; installed Laravel v13.43.0; 136 installed packages match all 136 locked name/version pairs, with no extras |
| Composer validation / platform | composer validate --no-check-publish passed; composer check-platform-reqs passed. No install/update performed |
| SQLite configuration | Inspected forced testing/sqlite/:memory:/empty DB_URL; PostgreSQL suite excluded; global RefreshDatabase remains disabled; no cached bootstrap configuration |
| PostgreSQL | Private profile is Git-ignored and APPROVED=no; guard source retains redirect-option rejection. No connection, password reset, permission operation, smoke test or migration |
| Codex instructions | This session read root AGENTS.md, shared AI workflow, module/repository/Ready-Done guidance and applicable project restrictions; .ai/rules absent. No Boost MCP tools exposed in this session; file presence is not a successful MCP connection |
| Antigravity | Actual instruction loading/MCP connectivity NOT VERIFIED; existing live verification/manual-reference procedure remains required for its implementation session |
| Hosted CI | NOT EXECUTED; commit/push/merge not authorized by this execution |
| Prior technical audit | Phase 0.8 technical closure retained as historical verified evidence; no repeat audit or newly claimed security-advisory audit |
| Source preservation | Original URS/112 wording, five ADRs, controlled addendum, 134 API rows, 21 decision IDs and ten deferred IDs retained; original source checksum rechecked |
| Deferred gates | Custom-role combination/schema/details, platform ADR application, client/guest/link/proof, privacy/provider/benchmark, frontend, NFR and recovery gates remain at their affected milestones; no approval response fabricated |

**Next action:** provide the already-approved final closure prompt so its selections and authorization can be matched to this recorded confirmation. Do not repeat joint approval. Record actual same-source owner-review/checksum, final author/reviewer assignments and agreed contracts only where that prompt or other evidence supplies them. Complete remaining session-specific/technical gates for the affected work; PostgreSQL is not a prerequisite for otherwise approved database-free P1-01/pure P1-12.

- Recorded **2026-11-28**, branch richa. Evidence: the user instruction “Final Owner Decision Reconciliation and Joint Approval Preparation”.
- **PHASE 0.9 — RICHA DECISIONS RECONCILED, JOINT APPROVAL PENDING**.
- Richa's eleven high-level directions: **RECEIVED / SELECTED**. New technical safeguards: **PROPOSED, not approved by either owner**.
- Brijesh approval **PENDING**; joint foundation approval **PENDING**; Phase 1 **NOT READY / NOT AUTHORIZED**.
- [Final technical verification](foundation-audit-final-verification.md) remains COMPLETE. No technical audit or correction is reopened.

## Current authority and source access

Original URS **v1.0 Draft**, 17,144 bytes, undated/unsigned; SHA-256 **DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B**. Original text, five accepted ADRs and controlled addendum v1.0 are unchanged. The [decision register](../requirements/decision-register.md#latest-richa-direction-reconciliation--2026-11-28) records transitions; earlier proposals below are history wherever they conflict.

Q-01 now explicitly **defers permanent shared-store selection**. A permanent cloud location is not a universal coding prerequisite. Both owners must nevertheless review the same authoritative version and verify matching checksum before approval. Owners can privately use an authorized temporary existing access arrangement; no copy/upload/access grant is performed here. Actual Brijesh same-source review is PENDING. Keep provenance, individual approval/date/evidence and controlled addendum change history; later permanent store/custodian/access arrangements remain tracked, not falsely completed.

All **112 requirements**, **134 proposed API operations**, **nine conditional modules**, **21 decisions**, **11 Richa-selected directions** and **ten deferred IDs** are retained. Richa selects full phased product scope, not release exclusions.

## Latest owner directions

| IDs | Richa's recorded direction | Change classification / remaining detail |
| --- | --- | --- |
| Q-01 | Original + controlled addendum; permanent storage deferred; same-version review/checksum required | Governance clarification; actual access/review evidence pending |
| Q-02 | All 112 requirements delivered in controlled phases | Reaffirmation; no requirement removal |
| Q-03 | SaaS Super Admin creates/approves agencies; Agency Admin creates/invites employees; no unauthorized agency self-activation | Clarification; proof/activation/recovery details pending |
| Q-04 | Fully customizable agency roles/permissions; full audited Super Admin agency management; preserve last active Admin | **Substantive revision** to earlier bounded-support assumptions; technical safeguards below proposed |
| Q-05 | Agency-member authentication first; retain future registered clients, secure guests and one cross-agency Pixera client identity | Scope deferral; no client auth/grants/linking/gallery sharing in initial implementation |
| Q-10 | AWS versus commercially licensed self-hosted Python benchmark, provider-neutral, approval before production choice | Reaffirmation of pending controlled Python clarification; evaluation details deferred |
| Q-12 | Minimum identity data, authorized access and separate consent/retention categories | Clarification; no invented periods/legal obligations |
| Q-18 | Platform/agency integration ownership; simulated invitation/recovery delivery until provider/ownership/proof approval | Clarification and live-delivery deferral |
| Q-19 | Candidate measurable targets remain discussion only | Reaffirmation; no approved/achieved numerical values |
| Q-20 | Closure preserves historical attribution; explicit backup/recovery/audit; retention/deletion/recovery detail gated | Clarification; no historical ownership cascade |
| Q-21 | Nine conditional modules; both developers implement dependency-safe work in parallel and cross-review | Allocation revision; no permanent implementer/reviewer; each assignment awaits both developers |

Q-06/07/08/09/11/13/14/15/16/17 remain **DEFERRED — NOT APPROVED**, at their original affected-module milestones.

## Proposed customizable authorization model

Agency owners can define tenant-specific role names/descriptions and select **application-supported agency permissions** from an explicit catalogue. Custom labels are not authorization. No arbitrary executable rule, SQL, policy code or platform permission may be invented by a tenant. Membership-role relationships, evaluation, changes and revocation are always agency-scoped; cross-tenant role references reject. An absent grant, disabled membership/role, unsupported capability or missing checked context denies access.

**Proposed invariants requiring joint approval:** deny by default; no agency role grants platform authority; no role bypasses tenant/resource/assignment/lifecycle policy; no delegation beyond the actor's approved delegable capabilities; API/resource enforcement remains authoritative; ordinary customization cannot remove protected administration continuity or rewrite audit.

Role combination is **not decided**. Recommended option for review: multiple flat role assignments per membership with union of approved agency permissions, evaluated only after hard tenant/lifecycle/protected constraints; no inheritance or explicit-deny precedence until specified. Alternative: one custom role per membership initially, allowing combined-duty custom roles; simpler evaluation but less flexible reuse. Explicit-deny rules/inheritance require a separate agreed algorithm and conflict tests. No role schema, package, inheritance rule or combination model is approved by this recommendation.

Role lifecycle proposal: create/revise/disable/archive with attribution and versioned change evidence; no destructive deletion of referenced history. Permission revocation takes effect at the next authorization check and invalidates affected cached/queued authority under an approved consistency model. Concurrent updates and pending work must recheck current role/membership state. Exact supported capabilities, delegation rules, role-combination semantics and revocation/cache policy gate P1-08 authorization implementation.

### Protected active administrator continuity

Propose a protected organization-administration designation/capability, separate from a tenant-chosen role name. An eligible active Admin requires active account and membership plus that designation and the approved minimum administration capability set. Ordinary role customization cannot fabricate platform authority or remove the final administrator's eligibility. Exact representation and protected capability set remain pending; no fixed role-table/schema is selected.

The post-change eligible-Admin count must remain at least one for every affected agency across membership removal/suspension, account closure/global suspension, role reassignment/deletion, permission revocation and bulk administrative changes. An intended replacement must become eligible before the outgoing final Admin loses eligibility, atomically where required.

Proposed concurrency approach: owning Action starts one transaction, locks the common agency administrative anchor before reading/modifying eligibility, then affected memberships/roles in stable order; global account changes lock all affected agencies in stable order. Validate the complete post-change state, audit and commit together; rollback all if continuity fails. Locking only the two different membership rows is insufficient. Tests must race different Admin removals and role/permission changes using PostgreSQL after verification. No locks/migrations are executed here.

Lost credentials, disabled final Admin, agency closure, operator departure and exceptional recovery require explicit approved procedures. No emergency bypass, unilateral archived-agency exemption or automatic recovery administrator is invented.

## Proposed full audited SaaS Super Admin agency management

Richa selected **full agency management with audit**, replacing temporary/read-only bounded support as the default business authority. Ordinary platform management is **not conditional on a temporary tenant support grant or Agency Admin consent** unless owners separately choose such a policy.

Implementation proposal: authenticate the platform actor, check explicit protected platform authorization for the operation, select the target agency deliberately, preserve target-scoped repositories/constraints, apply resource/continuity rules and audit administrative reads and writes. Record real actor, target agency/object, action, reason/correlation, time and outcome, including denials/failures; protect audit modification/access and establish auditable handling when audit persistence fails. No global tenant-scope disabling, universal permission-true shortcut or accidental target switching.

Distinguish platform authority from ordinary membership: a Super Admin need not become a member of every managed agency, and an agency role cannot grant that platform status. Sensitive reads and writes require the approved category/resource policy; full business management does **not** imply plaintext credentials, private authentication tokens, infrastructure secrets or unrestricted biometric access. Those fields remain protected/omitted by default pending explicit sensitive-data rules. Impersonation is separate and **not approved**. Infrastructure access is separate from application management authority.

This platform nonmember path conflicts with ADR-004's literal membership-only wording; P1-11 remains gated on joint safeguard approval and controlled ADR reconciliation. This is a pending proposal, not implementation or a reason to impose the superseded temporary-support model.

## Exact controlled amendment proposals — NOT ACCEPTED

**ADR-004 member/platform clarification proposed for joint review:**

> Pixera retains shared PostgreSQL multi-tenancy with explicit agency-owned data. Ordinary agency-member requests must resolve an explicitly selected active agency from the authenticated principal's currently valid membership and pass the relevant resource policy. Separately authenticated and explicitly authorized SaaS Super Admin operations may manage a deliberately selected agency through a distinct platform-administration origin without requiring ordinary membership or temporary tenant support permission. Each such read or write remains target-agency scoped, attributable and audited, and must enforce approved resource, sensitive-data and administrator-continuity protections. A platform role never disables tenant constraints globally; agency-defined roles cannot grant platform authority. Exactly one checked authorization origin and target context applies per operation. Missing, ambiguous or unauthorized context denies access.

**Security/guideline companion:**

> Caller-supplied agency IDs identify targets but do not grant membership or platform authority. Resolve and verify the actor's actual member or platform authority server-side; bind queries, nested resources, caches, jobs and audit to the checked target and origin. Do not combine origins to escalate rights. Full agency management does not grant plaintext secret/token access, infrastructure access, impersonation or biometric-policy exceptions.

**Proposed controlled addendum clarification for Q-03/Q-04/Q-05/Q-18/Q-21:**

> Richa selected Super Admin agency creation/approval and full audited agency management, tenant-customizable application-supported agency roles/permissions with protected last-active-Admin continuity, member-only initial authentication, simulated invitation/recovery delivery and parallel cross-reviewed work packages. Client/guest authentication, grants, linking and gallery access remain full-product requirements deferred from initial implementation. This records individual owner direction; detailed safeguards, schema, role combination, Brijesh acceptance and implementation authorization remain pending.

After actual joint approval, separately authorize versioned application of the amendment/addendum with evidence/history. Do not modify accepted ADRs or the current addendum from this package alone. Member-only context/selection logic is compatible with existing ADR-004; nonmember platform execution is not silently enabled by that safe scope.

**Future client proposal retained, not accepted or required before pure member work:** one Pixera client principal, explicit agency/resource/recipient entitlements and constrained guest grants, without agency membership/dashboard access or contact-match linking. Controlled ADR-004 extension and original URS §7 authorized-link/provenance interpretation still gate that future implementation. Historical client/recipient/booking/financial/gallery ownership is never transferred by login, linking, recovery or contact edits.

Q-10 retains the original Python wording and the existing proposed clarification: compare AWS Rekognition and commercially licensed self-hosted Python candidates through provider-neutral boundaries before production selection, with Q-11/Q-12/licensing approval before real-data evaluation. Joint controlled URS clarification is pending; ADR-005 itself needs no change. No benchmark/provider choice is required for unrelated P1-01.

## Member-first privacy, proof and delivery

Initial identity proposal uses existing global user ID, necessary name/contact and credential-hash/verification/session metadata, plus scoped membership/invitation/audit facts. Additional fields and their purpose/access require review; client contact histories remain M02-owned. Account suspension/closure revokes authority while preserving history and last-Admin continuity; exact recovery/deletion/retention policy remains gated. No retention duration or legal obligation is selected.

| Proposed initial information | Purpose and boundary |
| --- | --- |
| Existing global user ID | Stable attribution and references; never an authorization grant |
| Necessary display name | Human identification; visibility restricted to authorized actors |
| Minimum approved login/contact address | Login and invitation/recovery destination if approved; matching contact alone never proves identity |
| Credential hash and verification status/evidence | Authentication and approved proof lifecycle; no plaintext password or verification secret in API/audit |
| Session/security lifecycle metadata | Revocation and approved security controls; minimize collection and restrict access |
| Agency membership, invitation and administrative audit facts | Tenant-scoped eligibility, delegation and historical attribution; separate account status from membership |

These are conceptual field purposes, not a schema or authorization to collect real data. Telephone, address or additional profile fields need an explicit purpose before inclusion. Exact proof, access and retention rules remain pending.

Invitation and recovery delivery are **simulated only** until provider, owner and proof rules are approved. A fake delivery receipt means only a test dispatch was recorded: it does not verify a real address/person, activate an agency, accept an invitation, authenticate a user or establish recovery proof. Tests can supply explicit synthetic proof inputs but must label them as fixtures, not live recipient verification. No live emails/messages, production delivery tokens or external connections.

Approve verification factors, invitation/recovery lifetimes, replay/acceptance/activation/recovery transitions and identity audit/access/closure rules before affected authentication or persistence. Separate future media/biometric/financial/communications/backup retention and consent remain required at their own milestones.

## Brijesh joint approval checklist

For every row Brijesh may record **APPROVE / APPROVE WITH CONDITIONS / REQUEST REVISION**, actual date/evidence and conditions. All responses and joint statuses are **PENDING**. Richa's direction is recorded, but new proposed safeguards below are not attributed to her as approved.

| Item | Richa direction | Proposed safeguard / detail to review | Brijesh response | Conditions/changes | Joint status |
| --- | --- | --- | --- | --- | --- |
| 1 Same URS/checksum | Preserve v1.0; permanent store deferred | Both review DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B; record actual access/evidence | PENDING | Blank | PENDING |
| 2 Full product scope | All 112 in phases | No silent acceptance exclusions | PENDING | Blank | PENDING |
| 3 Agency/employee onboarding | Super Admin creates/approves agencies; AA creates/invites employees | Atomic first eligible Admin, verified invitation/activation; distinguish membership from future Workforce profile | PENDING | Blank | PENDING |
| 4 Custom roles | Fully customizable agency roles/permissions | Supported catalogue, tenant scope, delegation/protected capabilities; choose combination algorithm | PENDING | Blank | PENDING |
| 5 Full platform management | Full audited Super Admin agency management | Explicit platform origin/target, protected audit and sensitive-data rules; ADR amendment before execution | PENDING | Blank | PENDING |
| 6 Last active Admin | Replace before removal | Cover suspension/closure/role/permission changes and concurrent operations | PENDING | Blank | PENDING |
| 7 Initial authentication | Agency-member only | Sanctum/CSRF, no untrusted implicit tenant choice; platform path separately gated | PENDING | Blank | PENDING |
| 8 Future clients/guests | Preserve, defer implementation | One future client identity; no linking/grants/gallery access now; later ADR/source-link review | PENDING | Blank | PENDING |
| 9 Identity/privacy/history | Minimum data, authorized access, preserve attribution | Purposes, audit/access/closure and pending retention/proof rules | PENDING | Blank | PENDING |
| 10 Integration/simulation | Explicit platform/agency ownership; simulated delivery | Fake dispatch is never identity proof or live activation | PENDING | Blank | PENDING |
| 11 Face direction | AWS/licensed-Python benchmark | Controlled Python clarification, neutral ports; no provider chosen | PENDING | Blank | PENDING |
| 12 Parallel/cross-review | Both implement and review | Shared contracts first; disjoint work/file ownership | PENDING | Blank | PENDING |
| 13 Assignments | Actual assignments need agreement | Confirm or change each proposed package author/reviewer; no permanent roles | PENDING | Blank | PENDING |
| 14 First bounded task | P1-01 for review, not authorized by direction alone | No DB/auth/grants/frontend/services; synthetic tests and explicit authorization | PENDING | Blank | PENDING |
| 15 Standards/gates | Existing conditional foundation retained | Applicable standards, agent loading, PG/ADR/privacy/CI gates by affected work | PENDING | Blank | PENDING |

Richa approval of new safeguard details **PENDING**; Brijesh approval **PENDING**; joint foundation approval **PENDING**; actual work assignments **PROPOSED**; implementation authorization **PENDING / NOT GRANTED**.

Use the [revised Phase 1 plan](phase-1-implementation-plan.md) and [readiness checklist](phase-1-readiness-checklist.md). No future-module decision is made universally mandatory for the pure first task.

## Reconciliation verification — 2026-11-28

Lightweight checks confirm original checksum and exact wording for all 100 functional plus 12 non-functional requirements; all five accepted ADRs and the controlled addendum are byte-unchanged. The 134 API rows/owners are unchanged; 21 decision IDs comprise 11 selected directions and ten deferred IDs. All 14 work IDs and previous approval/plan/review history are retained.

Local link/anchor checks cover 45 Markdown documents, with the Boost generation input resolved from its explicitly documented repository-root base. Nine Mermaid blocks pass bounded header/quote/delimiter structure checks; no full Mermaid parser/rendering check was performed. Changed-document tables/fences and untracked whitespace pass. Two pre-existing raw-pipe table-format defects remain in unchanged audit evidence; they are outside this reconciliation scope. git diff --check passes.

Exactly 14 existing documentation files changed from the captured task baseline. Application/configuration/dependencies, original sources/ADRs/addendum, private profiles, testing guards, audit evidence and all five source ZIPs are unchanged. No PostgreSQL connection or application quality-gate rerun occurred. Technical audit closure is preserved, not re-executed or converted into owner approval.

<details>
<summary>Earlier Phase 0.9 preparation — historical proposal, superseded where inconsistent with the latest Richa directions</summary>

# Pixera foundation approval package

- Prepared: **2026-11-28**; repository technestwebsolution/Pixera; branch richa.
- Status: **PROPOSED — OWNER APPROVAL PENDING**.
- Technical Phase 0.8 closure: **COMPLETE**, preserved from the [final independent verification](foundation-audit-final-verification.md).
- Foundation acceptance: **PENDING JOINT OWNER APPROVAL**. Phase 1: **NOT READY / NOT AUTHORIZED**.
- This package prepares decisions; no recommendation, blank signature, prior direction or technical test result constitutes approval.

## Authority, document inventory and preserved baseline

Business source: original **URS v1.0 Draft**, undated/unsigned, 17,144 bytes; SHA-256 **DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B**. See [source study](../requirements/urs-analysis.md). The repository URS.md is empty and is not the specification. Original private material is not copied or published here.

| Authority / purpose | Actual documents |
| --- | --- |
| Original wording and interpretation control | Original attachment identified in the study; [addendum v1.0](../requirements/urs-addendum-v1.0.md), [112-row traceability](../requirements/requirement-traceability.md), [decision register](../requirements/decision-register.md), [owner review](../requirements/owner-decision-review.md), [workflows](../requirements/business-workflows.md) |
| Accepted architecture | [Five ADRs](../architecture/decisions/README.md): modular monolith, domain repositories/Eloquent, same-repository Vue/API/Sanctum, shared PostgreSQL tenancy, provider-neutral comparative face benchmark |
| Proposed design | [System](../architecture/system-overview.md), [modular architecture](../architecture/modular-architecture.md), [tenancy](../architecture/multi-tenancy.md), [database](../architecture/database-design.md), [API](../architecture/api-standards.md), [security/NFRs](../architecture/security.md), [face recognition](../architecture/face-recognition-architecture.md), [integrations](../integrations/README.md), [nine-module catalogue](../modules/README.md) |
| Development conventions | [Coding](coding-standards.md), [modules](module-development-guide.md), [repositories](repository-pattern-guide.md), [frontend](frontend-standards.md), [collaboration](collaboration-workflow.md), [Ready/Done](definition-of-done.md), [roadmap](implementation-roadmap.md) |
| Execution and agent instructions | [Testing](../testing/testing-strategy.md), [quality gates](quality-gates.md), [shared agent workflow](ai-agent-workflow.md), root AGENTS.md/CLAUDE.md and installed applicable skills |
| Immutable audit history | [Original audit](foundation-audit.md), [corrections](foundation-audit-corrections.md), [previous verification](foundation-audit-verification.md), [final focused verification](foundation-audit-final-verification.md) |
| Current approval and next work | This package; [Phase 1 plan](phase-1-implementation-plan.md); [readiness checklist](phase-1-readiness-checklist.md) |

Preserved counts: **100 functional + 12 non-functional requirements**, 112 original IDs/wording, five accepted ADRs, nine conditional business modules, **134 proposed API operations**, 21 decision IDs, **11 Richa-selected directions + ten deferred decisions**. Planned AC/test mappings are not implemented acceptance evidence.

## Consolidated Phases 0.1–0.8 status

| Phase | Evidence-based disposition |
| --- | --- |
| 0.1 | Separate historical scope/signoff is not identifiable in the supplied canonical phase records. Current repository foundation exists; do not invent a phase title, completion certificate or new audit requirement. Owners may supply historical references during package approval. |
| 0.2 | Separate historical scope/signoff not established by named records. Existing project/dependency evidence is incorporated in the closed technical audit; no repeated technical audit required. |
| 0.3 | Separate historical scope/signoff not established by named records. Accepted ADRs and current foundation evidence remain authoritative irrespective of missing phase labels. |
| 0.4 | Original study, classification, design, traceability and reconciliation prepared; **awaiting joint approval**, controlled ADR-004/source-link reconciliation and dependent details. |
| 0.5 | Coding/module/repository/frontend/Ready/Done standards prepared; **provisional, awaiting owner/development review**, not implementation authorization. |
| 0.6 | Shared agent configuration/workflow prepared and current-agent consumption evidenced; **awaiting live verification** of each developer's actual Codex/Antigravity/Boost instruction loading. |
| 0.7 | Local testing/static analysis/CI/export/security foundation prepared and locally verified; **PostgreSQL live identity/role/smoke/migration checks and hosted CI pending**. Runtime/business features are not certified. |
| 0.8 | **Final independent local technical verification COMPLETE**; FA-004/FA-010/V-001/V-002 closed. Unchanged design approvals/governance and historical exposure remain gated/residual, not reopened technical defects. |

Technical closure evidence records 330 security checks, 49 Pest tests/63 assertions, zero PHPStan errors, passing Pint/Composer and no known advisories at that execution. These are historical verified results, **not rerun or represented as current production guarantees** in this documentation task. Native symlinks, hosted CI and PostgreSQL retain their documented limitations.

Actual inconsistencies: ADR-004's literal membership-only rule conflicts with proposed registered nonmember resource grants; URS §7 rule 8 needs explicit persistent-link interpretation; URS §6 names Python while ADR-005 benchmarks providers. Reconciliation proposals below do not silently edit either source. Older “URS unavailable”, “Phase 0.5 not begun” or unverified-audit status statements are dated history; this package records current evidence without rewriting it.

## Q-01 governance and shared authorized access

Recommended arrangement: an **owner-approved private shared document store** already controlled by the organization, with authenticated named Richa/Brijesh read access, a named custodian, version history and recovery. A private organizational SharePoint/Drive or an approved restricted company share are alternatives; no particular service is selected, provisioned or granted access by this package.

Approval procedure:
1. Both owners nominate the actual location/custodian and authorize the exact original/addendum for that restricted store. Keep private URLs and credentials outside Git.
2. Custodian retains an immutable original, records version/status/provenance/17,144-byte length/checksum and grants both owners least-privilege access.
3. Each owner independently opens the actual source and checks its checksum; record named reviewer/date/reference without publishing private material.
4. Jointly approve the existing addendum v1.0 or request a controlled successor containing the agreed Q-05/source-link wording. Keep original requirement wording unchanged.
5. Future changes require original IDs, rationale, alternatives, impact on ADR/design/API/tests/milestones, actual named approvals/date and version history. No renumbering/deletion without an explicit lineage/change record.
6. Designate revision custodian and substitute, access revocation, retention/backup responsibilities; values remain Q-12/Q-20 pending where not required for immediate handoff.

**Actual shared publication/access: PENDING.** Exact owner action: nominate the private store and custodian, authorize publication, then provide evidence that both owners accessed the same checksum. This task performs none of those external actions.

## All 21 decision dispositions

“Selected” below preserves Richa's direction; it is not joint ratification or a request for her to select the same option again.

| ID | Existing direction / fence | Approval timing |
| --- | --- | --- |
| Q-01 | Preserve original + controlled addendum; Richa selected | Joint source authority/access procedure before governed implementation handoff |
| Q-02 | All 112 requirements remain product acceptance baseline; phased delivery only | Joint baseline/scope ratification before coding; no implied release exclusions |
| Q-03 | Invite/approval-led onboarding; agency + first eligible Admin atomic | Approve invitation/activation/recovery transitions before onboarding implementation |
| Q-04 | Explicit capabilities/memberships/assignment/support; protect last eligible Admin | Approve minimum matrix/lifecycle before authorization implementation |
| Q-05 | CUSTOM guests + registered clients; global identity, scoped explicit grants | Approve reconciliation or explicit member-only fence before affected implementation |
| Q-06 | DEFERRED — NOT APPROVED: booking lifecycle/conflicts | Before bookings/scheduling contracts; keep early interfaces conditional |
| Q-07 | DEFERRED — NOT APPROVED: financial formulas/rounding/history | Before finance contracts/monetary implementation |
| Q-08 | DEFERRED — NOT APPROVED: reporting definitions/reconciliation | Before authoritative reports; preserve historical source facts meanwhile |
| Q-09 | DEFERRED — NOT APPROVED: editing/selection states/limits | Before task/selection implementation |
| Q-10 | Richa selected provider-neutral AWS/licensed-Python benchmark interpretation | Joint source clarification before face evaluation; no block on unrelated member foundation |
| Q-11 | DEFERRED — NOT APPROVED: benchmark methodology/thresholds | Before evaluation; privacy/licensing before real data |
| Q-12 | Richa selected separate consent/retention categories | Approve identity/access/audit minimum before relevant data handling; other categories later |
| Q-13 | DEFERRED — NOT APPROVED: formats/limits/delivery | Before affected media work; do not freeze early storage contracts implicitly |
| Q-14 | DEFERRED — NOT APPROVED: delivery/retry/uncertainty | Before even early admin-enquiry delivery; full messaging later |
| Q-15 | DEFERRED — NOT APPROVED: language fallback | Before any dependent message-language choice, including early notifications |
| Q-16 | DEFERRED — NOT APPROVED: referrals | Before attribution/reward implementation; conditional early interfaces |
| Q-17 | DEFERRED — NOT APPROVED: branding | Before branding; early settings must not commit unrestricted themes |
| Q-18 | Richa selected explicit platform/agency integration ownership | Approve credential/privacy boundary before identity integrations; providers later |
| Q-19 | Candidate numerical targets are discussion only | Approve applicable assumptions before dependent sizing/acceptance; release evidence later |
| Q-20 | Explicit backup/recovery/audit coverage, no verified implementation | Minimum identity audit/responsibilities before data; RPO/RTO/restore evidence before dependent operations/release |
| Q-21 | Nine conditional modules; no accepted allocation | Joint baseline/contracts/standards and bounded task allocation before shared coding |

## Exact proposed Q-05 / ADR-004 reconciliation

**Compatibility judgment:** the registered-client entitlement proposal is not compatible with the literal current membership-only sentence. Recommendation: jointly approve the following controlled amendment, then separately authorize its application to ADR-004 with dated rationale/history and affected ADR/source references. Alternative: a superseding ADR preserving/linking the accepted original; or explicitly fence all client-resource work and proceed only with approved member-only scope. No automatic membership creation for clients is recommended.

Proposed replacement for the active-agency paragraph in ADR-004 Decision:

> Pixera uses shared-database multi-tenancy with agencies as tenant boundaries. Agency-member requests must authenticate and resolve one active agency from the principal's currently valid memberships, then pass the owning resource policy. Registered-client resource requests may resolve an agency only through an explicit, currently valid agency/resource/recipient-scoped entitlement bound to that authenticated principal. Guest requests may resolve an agency only through a purpose-limited, currently valid resource/recipient-scoped grant. Client entitlements and guest grants confer no agency membership, tenant-administration capability or unrelated agency access. Each request selects exactly one authorization origin and tenant/resource context; permissions from different origins are never combined. Global account operations do not imply tenant authority. All tenant data access remains explicitly scoped, policy-authorized and fail-closed.

Proposed companion text for Q-04 support, requiring the same controlled approval:

> Platform support access to tenant data requires a distinct, explicitly approved authorization bound to the named support actor, agency, purpose, permitted actions and time scope, with attributable audit. A platform role alone grants no tenant-data access. Support authority is not agency membership or client authority and cannot combine with another origin to increase permissions. Deny tenant support until its authorization, approval and revocation policy is approved and implemented; no emergency bypass is implied.

Proposed corresponding Security considerations replacement/clarification:

> A caller-supplied agency identifier is a locator, never authority. Member administration requires current membership and capability. Client and guest operations require the exact verified entitlement/grant, tenant, resource, recipient, permitted action and current lifecycle state. Reject missing, ambiguous, foreign or revoked context. Login, matching email/telephone, registration, account linking and possession of another origin's cookie do not authorize access. Queues, caches, reports, storage and cross-module calls preserve the same checked origin and tenant/resource boundaries.

Implementation-guideline clarification proposed alongside it: member tenant selection and member APIs remain membership-only; client resource-context selection is a distinct grant-scoped operation, not a tenant switch. The existing shared PostgreSQL, composite constraints and cross-tenant negative-testing obligations stay unchanged. These paragraphs are **PROPOSED TEXT ONLY**, not an effective amendment.

The same literal ADR issue also affects nonmember platform support. Q-04/Q-21 must approve the companion support text before P1-11 enables that path. A member-only initial scope fences both client-resource and nonmember support exceptions; it does not create an implicit alternative to ADR-004.

Proposed controlled URS addendum wording for §7 rule 8:

> Guest gallery access originates from an explicitly authorized sharing link. Registered persistent access may be issued only after verified recipient/account proof and an explicit authorized sharing reference, preserving that link/share provenance in an expiring, revocable agency/gallery/recipient entitlement. Subsequent authenticated access uses that entitlement and current gallery policy, without requiring the raw link secret on every request. Registration, contact matches and identity association alone never create access.

Owners may instead require fresh link proof on every access; that changes persistent-access UX and grant lifecycle. Recommended persistent entitlement interpretation preserves authorized-link provenance, expiry and revocation while avoiding repeated exposure of link secrets. Exact proof/recovery/recipient permissions remain pending, not settled by the paragraph.

### Actor, session and historical boundaries

- **Agency members:** Sanctum first-party session, CSRF on mutations, session rotation on login/privilege changes, logout invalidation, current membership/capability and explicitly selected agency. Tenant switch reloads authorization and clears tenant caches; late responses cannot cross contexts.
- **Registered clients:** one global login can hold separately authorized agency relationships; no agency list/dashboard from login alone. Recovery proves account control and invalidates affected sessions; it never restores grants or links by matching contact data. Recovery factors/lifetimes are owner decisions before that implementation.
- **Guests:** separate limited-purpose expiring/revocable grant and CSRF/session semantics, exact agency/gallery/stable recipient scope; no staff membership/dashboard. Proof and raw secrets kept out of logs; no cookie permission union.
- **Historical ownership:** stable tenant CRM clients and gallery recipients remain distinct from global users. Linking/unlinking, contact edits and recovery never transfer bookings, payments, galleries, selections, consent or communication history. Changes retain actor/time/reason and restrictive history references; approved future transfers need their own rule.
- **Revocation:** authorization is rechecked on reads, writes, retries and queued work; unlink/suspension blocks dependent authority immediately, while invalidation/erasure completion is tracked separately. Cleanup authority is not user access.
- **Required negative tests:** nonmember/foreign tenant; same-agency foreign recipient/resource; cross-origin cookie union; contact-match linking; expired/revoked grants; stale context/jobs/cache; recovery/linking history transfer; last-admin race. Runtime claims require future feature and PostgreSQL tests.

## Proposed minimum foundation permission matrix

P = explicit platform capability; AA = eligible Agency Admin; PV = Photographer/Videographer; ED = Editor; R = registered client; G = guest. “Deny” is the proposed default, not an implemented control. No future finance/gallery permission is finalized here.

| Operation | P | AA | PV / ED member | R / G | Conditions / confirmation |
| --- | --- | --- | --- | --- | --- |
| Invite/approve agency and first Admin | Explicit onboarding capability | No platform onboarding | Deny | Deny | Atomic agency/first eligible Admin; verify invite recipient; no public agency registration |
| Manage platform agency lifecycle metadata | Explicit bounded platform capability | Own permitted agency profile only | Deny | Deny | Agency suspension/closure authority, retention and last-admin exception need explicit policy |
| Invite agency members | No implicit tenant power | Own agency and approved assignable roles | Deny | Deny | Inviter cannot grant capabilities they cannot delegate; recipient/expiry/replay verified |
| Accept membership invitation | Own exact invite as authenticated person | Same | Same | Global account may accept only its verified invite | Client identity alone is not membership; acceptance is separate audited membership creation |
| Suspend/remove member or change role | Only approved support path | Own agency, scoped role authority | Deny | Deny | No self-escalation; no removal/demotion of last eligible active Admin; concurrent changes serialize |
| Switch member agency | Only if separately a member | Own active memberships | Own active memberships | Deny without separate membership | Membership rechecked; platform role is not membership |
| Read/update own account | Own account | Own account | Own account | R own account; G no account API | No contact-based ownership transfer; sensitive changes require approved reauthentication |
| List tenant members/admin data | Only approved support path | Own agency, approved fields | Only later explicit role/assignment need | Deny | Never expose token hashes, credentials or unrelated personal data |
| Support access to tenant data | Separate scoped audited support grant | Approve support request if policy permits | Deny | Deny | Recommend read-only initially, tenant/purpose/time bound, named actor, no self-approval/impersonation; exact approval/expiry pending |
| Client/guest gallery access | No implied access | Future explicit media policy | Future assigned-resource policy | Future exact entitlement/grant only | M06/Q-05 permissions deferred; deny until implemented/approved |

Recommended lifecycle: invited → verified/accepted → active; suspended/revoked/expired states deny new authority; agency suspension blocks tenant operations while separately approved operational recovery remains auditable. Exact expiry, reactivation, final-admin recovery, account suspension effects and support consent are **Q-03/Q-04/Q-05 pending**. No unrestricted Super Admin bypass or arbitrary role string from a request is permitted. Support must fail closed if authorization/audit cannot be established.

## Minimum identity privacy and integration boundary

Approve before identity/auth data implementation: required identity/contact fields and purposes; who can see/change them; invite/recovery proof and session lifecycle; membership/suspension/deletion rules; audit event/access/redaction responsibilities; historical attribution and a safe account-closure process. Recommendation: disable access and revoke sessions/memberships first, prohibit destructive cascading history removal, and require reviewed category-specific deletion/retention handling. This does not approve indefinite retention or a legal timetable.

Audit minimum proposal: onboarding, invites/acceptance, authentication outcomes without secrets, tenant selection, role/support changes, recovery/suspension and revocation; actor, target agency/object, outcome, time and correlation/reason. Never passwords, raw links/proofs, session IDs, full sensitive payloads or biometric data. Audit access is capability-scoped; retention, lawful basis/jurisdiction and deletion timelines require named owner decisions before storing relevant real data.

Minimum identity data proposal: reuse the existing global user identifier, name/email and framework credential hash/verification/session metadata only as needed; do not make telephone, extra profile fields or a global CRM profile mandatory. Keep agency/user membership, capability/status/lifecycle and invitation recipient/token-hash/expiry/provenance tenant-scoped. Raw passwords, invite/recovery secrets and session credentials never enter resources or audit. Agency clients/contact histories remain M02-owned, distinct from login identity. Exact additional fields, proof factors/lifetimes, access and retention require approval before persistence or real-data use.

Recommended invitation baseline for approval: an explicitly issued, one-use, expiring invitation accepted by its verified intended recipient under the appropriate account session; issuer/delegation authority, recipient proof and atomic acceptance are checked independently. Email equality alone is insufficient. Owners must approve concrete proof/recovery and lifetime policies; none is numerically selected here. Global-account suspension/deletion must preserve final-Admin eligibility across all affected agencies, using a reviewed handoff/recovery path. Original URS §7 rule 2 is not waived for archived or suspended agencies by this proposal.

Q-18 recommendation: explicit owner/payer/operator for any authentication/invitation delivery account; secrets via restricted configuration/secret references, never public resources or tenant-selected destinations. No live sending until provider/region/account and proof/delivery behavior are approved. Local fakes can precede provider selection. Shared platform provider accounts cannot infer a tenant: retain the existing trusted outbound-operation correlation contract.

Media, biometrics, finance, communications and backup policies stay separate and gated before their affected work. No retention period, legal obligation, cloud region or provider is selected here. NFR/backup targets may remain pending for unrelated pure-logic work; relevant operational commitments cannot be hardcoded meanwhile.

## Exact Q-10 joint approval wording

> We approve interpreting the original URS §6 Python Face Recognition Service as a commercially licensed self-hosted benchmark candidate and optional service boundary, rather than a mandatory production provider. Pixera will compare AWS Rekognition with commercially licensed self-hosted Python alternatives through provider-neutral Laravel interfaces. No production provider is selected until approved benchmark, accuracy/false-match, privacy/consent/deletion, residency, performance, operating-cost and licensing evidence is reviewed. Q-11 methodology/thresholds and applicable Q-12 approvals precede evaluation with real data.

This requires **controlled URS clarification/addendum approval**, not a change to ADR-005, which already specifies that comparison. Preserve the original Python wording and ADR. Q-10 approval is not a prerequisite for unrelated member-only Phase 1 work, and no benchmark/AWS/Python installation is authorized by this package.

## Consolidated joint approval sheet

All responses are **PENDING**. Richa's eleven selections are already recorded; ask Brijesh to ratify those directions, and both owners to approve new details and exact scope rather than re-selecting historical options.

| Review item / IDs | Exact confirmation requested / recommendation | Alternative / implication | Blocks |
| --- | --- | --- | --- |
| Baseline authority Q-01/Q-02/Q-21 | Jointly accept original checksum, full 112 scope, controlled addendum process, conditional nine modules and provisional standards for the bounded plan | Amend identified details with versioned rationale; no silent requirement exclusion | Any governed Phase 1 coding |
| Shared source Q-01 | Nominate private store/custodian and verify both owners' actual access | Restricted existing company share instead of managed document store | Reproducible joint review/handoff |
| Membership/permissions Q-03/Q-04 | Approve the minimum matrix, invitation/activation rules, last-admin protection and explicit support scope | Defer support implementation with default denial and explicit scope fence; no platform bypass | Affected onboarding/authz |
| Client/source/ADR Q-05/Q-21 | Approve proposed ADR-004 amendment + persistent link-provenance interpretation and a controlled amendment task | Require link proof each access; or member-only first scope with all client-resource work fenced | Client authz/schema; any member scope needs explicit fence |
| Identity privacy Q-12/Q-20 | Approve identity purposes/access/closure/audit responsibilities and name pending retention/proof decisions | Narrow first task to pure synthetic context logic, no persistence or real data | Identity/auth data handling |
| Account/proof/integration Q-05/Q-18 | Approve session/recovery/invitation proof requirements and ownership boundary; live delivery separately gated | Keep external delivery disabled/faked until approved | Auth/recovery/invites/integration, not pure logic |
| Targets/operations Q-19/Q-20 | Approve only applicable task assumptions and ownership; retain numerical/RPO/RTO/retention targets pending | Restrict scope to avoid relying on unapproved assumptions | Dependent design/operations/release |
| Face interpretation Q-10 | Jointly accept the exact clarification above | Preserve Python as mandatory production constraint, requiring controlled conflict resolution | Face evaluation only |
| Allocation/authorization Q-21 | Approve proposed owner/reviewer, shared-file ownership, first task and its exclusions in the plan | Revise allocation; Brijesh's acceptance cannot be inferred | Shared coding / exact authorized task |

For each row record: Richa response **PENDING**; Brijesh response **PENDING**; approved scope/exclusions **blank**; actual date/evidence reference **blank**. “Approve with conditions” must list each fence and affected milestone; silence/time elapsed is not approval.

### Package approval record

| Owner / decision | Recorded evidence | Current status |
| --- | --- | --- |
| Richa — eleven historical directions | Existing Phase 0.4.11 direction record | OWNER DIRECTIONS SELECTED; not new package/detail approval |
| Richa — this package, amendment/details and Phase 1 scope | None supplied | PENDING |
| Brijesh — directions, package, amendment/details and allocation | None supplied | PENDING |
| Joint foundation acceptance | None supplied | PENDING |
| Exact Phase 1 task authorization | None supplied | NOT AUTHORIZED |

Use the [readiness checklist](phase-1-readiness-checklist.md) for technical owner actions and authorization fields. Package preparation is complete; no foundation or implementation approval is granted.

## Preparation verification — 2026-11-28

Lightweight documentation checks passed: 45 Markdown documents, 915 local link occurrences and 199 anchor references; table/fence checks on the three new documents; bounded structure checks on ten existing Mermaid diagrams; syntax-only parsing of the documented PowerShell command; tracked and untracked whitespace. Full Mermaid rendering is unavailable and was not claimed. No application/Composer/Pest/PHPStan/security audit was rerun for Markdown-only planning.

Verified 112 exact original requirement bodies, 134 unique API method/path pairs with single owners and 21 decisions (11 selected, ten deferred). Of 161 captured pre-existing files, only the authorized roadmap navigation changed; three requested approval/planning documents were added. Original URS/checksum, ADRs, addendum, decision history, four audit reports, prior developer changes, application/configuration, dependencies, private environments, PostgreSQL guards/approval=no and all archives remain unchanged. The frozen archive intentionally does not include this later approval package; no export was regenerated.

</details>

</details>

## Agency administration and team management amendment — 2026-12-03

Authority: the owner's current agency-administration implementation request and subsequent specific reply **“Approve backup, upgrade and local activation”**. This authorizes direct pending employee creation plus explicit invitation acceptance, customizable agency roles, four default templates (Agency Admin, Photographer, Videographer, Editor), full agency settings, private logos and the implemented capability catalog. Richa owns implementation; Antigravity independent review remains pending. This is no claim of new signatures, complete Phase 1 acceptance, production readiness or live recipient verification.

Existing registration/login, global identity separation, explicit agency selection and the monochrome design remain binding. Multiple membership roles are preserved. Existing-user matching never creates membership or changes credentials; new identities remain pending until approved activation. Simulated delivery is not proof or actual delivery. The separately proposed local-secret CLI exception is still pending; no acceptance endpoint or usable-secret output is enabled.

The owner reported all ten prior registration/login/dashboard/logout/refresh/mobile acceptance checks passed. Record as **owner-reported manual acceptance**, not independent browser verification.

Operational approval applies only to storix/public on 127.0.0.1:5432: private backup, the incremental 2026_12_03_150000 migration, explicit initial-admin template upgrade for the existing agency and PIXERA_ADMINISTRATION_ENABLED=true. Credentials, APP_KEY and PGSQL_TEST_APPROVED=no are unchanged. See [implementation evidence](agency-administration.md). Current development connection remains privileged and non-TLS; production policy and guarded PostgreSQL test evidence remain separate.

## Employee onboarding and recovery source authorization — 2026-12-03

The owner authorizes complete source and synthetic testing for employee activation, explicit new/existing-user invitation acceptance, native password recovery/reset, signed verification, provider-neutral SMTP support and Vue pages. Richa implements; Antigravity independent review and actual runtime acceptance remain pending. Manual browser testing is explicitly deferred and does not block this source task.

Specific operational answer: **Keep database schema unchanged**. No new backup/migration, private flag change or SMTP send is approved or performed. The source-only lifecycle migration and runtime routes remain gated. SMTP preference is not provider/credential/sending approval. The proposed email-link possession policy remains pending. Existing local unverified self-registration permission does not authorize employee activation.

See [the source implementation and gate record](identity-runtime-activation.md#employee-onboarding-and-recovery-source-milestone--2026-12-03). Original requirements, accepted ADRs, prior owner decisions and existing registration/administration approvals remain intact.

## P1-11 platform source authorization — 2026-12-03

The owner authorizes Richa to implement a distinct SaaS Super Admin platform: source-only incremental persistence, secure interactive first-admin bootstrap, platform sessions/capabilities, bounded agency/membership management, settings/audit, Vue and synthetic tests. This is explicit platform P authority, not a membership bypass or impersonation grant. Existing owner decisions and ADRs are preserved; this task does not authorize live schema/data changes, provisioning or runtime activation.

Platform proof policy remains unselected; trusted operator creation does not verify email and the agency local exception does not apply. Additional platform-admin lifecycle/privilege workflows remain unavailable pending their approved authority model. Manual browser acceptance remains deferred. [Implementation and future activation runbook](platform-administration.md).
