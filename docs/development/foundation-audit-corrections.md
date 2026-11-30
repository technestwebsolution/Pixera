# Pixera Phase 0.8 — Audit correction register

- Date: **2026-11-27**, Asia/Calcutta; branch: **richa**.
- Status: **PHASE 0.8 — CORRECTIONS IMPLEMENTED, PENDING INDEPENDENT VERIFICATION**.
- Phase 1: **NOT READY**. Local correction verification is not independent acceptance or owner approval.
- Source evidence: [independent audit](foundation-audit.md), preserved unchanged. Original counts: Critical **0**, High **2**, Medium **7**, Low **2**, Informational **2**.
- Every finding below has independent verification status **PENDING**. Severity describes the original finding, not a newly certified residual score.

## Findings, corrections and outstanding gates

| Finding / original severity | Correction and changed-file evidence | Local verification | Remaining risk / owner decision / implementation gate |
| --- | --- | --- | --- |
| FA-001 — Five Composer advisories / High | Targeted four-package security patch in composer.lock; no composer.json change. Exact versions and advisory IDs below. | Composer audit: zero advisories; metadata/platform pass; 136 installed = 136 locked, no extras; install dry-run has no operations. | Advisory evidence is time-sensitive; independent dependency review pending. No unrelated dependency upgrade is authorized. |
| FA-002 — Callback tenant ambiguity / High | [Integrations](../integrations/README.md#proposed-callback-correlation-protocol--fa-002), [database](../architecture/database-design.md), [API](../architecture/api-standards.md), [security](../architecture/security.md), [workflows](../requirements/business-workflows.md), module catalogue and system overview now require raw-signature verification, exact configured account and trusted persisted outbound-operation correlation before tenant mutation; ambiguous mappings fail closed. Account/event deduplication, lifecycle rechecks and redacted audit are explicit. | Reviewed shared-account, replay, unknown/ambiguous reference and worker paths as proposed design cases. No provider tests or implementation claimed. | Q-14/Q-18 signature, in-flight revocation, retries and provider details remain pending. Approve protocol and test adapters before live callbacks. |
| FA-003 — Git/CI private-source gaps / Medium | .gitignore covers registry/MCP variants, key families, SQL/backups; CI invokes new check-source-security.ps1 -TrackedOnly. Shared source-export-policy.ps1 inspects tracked files even when ignored and narrowly validates legitimate root .npmrc and local Boost MCP configuration. | Current working source and tracked-only checks pass; synthetic forced tracked-but-ignored environment is rejected. CI YAML parses, actions use full SHA pins and contents:read; credentials are not persisted by checkout. | Working-tree scan is not Git history/index-object forensics and cannot revoke pushed credentials. Hosted CI remains pending. No tracked file was removed automatically. |
| FA-004 — Unknown bare credential bypass / Medium | Shared scanner recognizes unfamiliar quoted/unquoted, case-varied credential keys, registry values, credential URLs and simple env/config/getenv literal fallbacks; legitimate empty/placeholders, references, casts and exact public metadata remain allowed. | Expanded synthetic checks pass; current-source check passes without displaying values. | Heuristic, not a semantic secret detector; complex expressions, encoding/binaries and unknown stores need review. [Scanner limitations](source-export-security.md#scanner-and-platform-limitations) remain explicit. |
| FA-005 — Mutable historical attribution / Medium | Database/API/workflow/security/module documentation preserves same-agency originating CRM client and immutable historical references/snapshots across bookings, finance, galleries, selections and interactions; linking/contact edits cannot reattribute history. | Cross-document review confirms account identity is separate from business attribution; reassignment denied pending an explicit reviewed rule. | Q-05/Q-06/Q-07/Q-08/Q-12 transfer, reports and retention details remain pending. No approved transfer behavior or schema implementation. |
| FA-006 — Shared allowance race / Medium | Database/API/workflow/module documentation defines unique agency/gallery/subject allowance owner, scoped references, atomic first creation and shared locking before count/write; guest and registered origins share the same owner. | Reviewed duplicate first-use and multiple-set concurrency cases and immutable submitted snapshots in proposed design. | Q-05/Q-09/Q-21 limits, adjustments and reopening require approval. PostgreSQL concurrency/constraint tests remain planned, not executed. |
| FA-007 — Multiple API owners / Medium | API inventory has one authoritative M01–M09 owner per operation; collaborating modules have a separate column. Module catalogue clarifies owner Action transactions and public cross-module interfaces. | 134 unique proposed API IDs, each with exactly one owner; existing API-001–125 retain method/path/source mappings. | Dependent permissions/business details remain provisional. No endpoints implemented or contract accepted through this correction. |
| FA-008 — Async completion gap / Medium | API/system/database/integration/workflow/security docs define 202 acceptance versus completion, operation/status resource, authorized polling, idempotency, terminal states, classified retry/timeouts and audit. API-126–134 add nine gated supporting status/intake/privacy operations. Imports/exports use only a conditional technical protocol, not new business scope. | Inventory and status-consumer review; JSON contract examples checked. No live queue/provider claim. | Business retry/timeouts, public-intake verification, consent and linking remain gated. Status access must not leak another tenant or survive revocation beyond an explicitly approved receipt rule. |
| FA-009 — Local unsigned URS / Medium | [Decision register retention process](../requirements/decision-register.md#secure-shared-source-retention-and-approval-process--fa-009) defines approved private shared storage, named custodians, both owners' access, checksum and actual approval/change history. No original source copied into Git or archive. | Original checksum and all 112 verbatim requirement rows verified; original, addendum and ADRs unchanged. | **Process documented; shared publication, access and joint approval remain PENDING.** Owner-approved store/custodian and actual access evidence required before governance closure; no signatures fabricated. |
| FA-010 — Narrow export regressions / Low | test-source-export.ps1 retains prior tests and adds unknown assignment forms, source exceptions, private environment loading, tracked-ignored files, link guards, destinations, output preservation, ordinal case-distinct inventory and duplicate JSON properties. | **176 checks pass**, synthetic fixtures only; parent junction rejection passes. | Windows host cannot create file symlinks; that case is explicitly unavailable, not passed. Linux hosted execution remains pending. |
| FA-011 — Stale source ZIP / Low | Hardened export-source.ps1 uses the shared verified-file/inventory policy. Previous sanitized ZIP preserved under a distinct ignored name; refreshed final pixera-source.zip verified after documentation changes. | Exporter rereads/scans entries, verifies selected bytes/count and refuses overwrite. Final handoff records final file/placeholder count and SHA-256; archive hash is not embedded in its own contents. | Source ZIP is a reviewed snapshot, not the private original URS or a historical-secret guarantee. Independently compare final members/hash before external sharing. |
| FA-012 — Unapproved foundation / Informational | Roadmap links this register and retains all existing owner/technical gates. Richa's 11 directions and ten deferred decisions remain unchanged; no self-approval. | Decision IDs Q-01–Q-21 and approval restrictions reviewed. | Joint approval, Q-05/ADR-004, authorized gallery links, Q-10, detailed permissions/privacy/NFR/recovery/frontend tooling, PostgreSQL, hosted CI and instruction-loading checks remain pending. Phase 1 NOT READY. |
| FA-013 — Historical exposure / Informational | Source-export security documentation preserves the historical external-copy warning and trusted/quiescent checkout limits. | Legacy quarantine was not opened, copied, restored or deleted; private environments remain unchanged. | Quarantine cannot eliminate previous external copies or prove no prior exposure. Owner-led historical inventory/credential response requires a separately authorized review; no rotation in this task. |

All architecture corrections above are **Proposed design clarifications**, subject to existing accepted ADRs and owner gates. FA-009, FA-012 and FA-013 are documented processes/gates/residual risks, not completed external governance or exposure remediation.

## Targeted dependency evidence

PHP **8.5.13**, Laravel **13.43.0** preserved. The first three-package dry run could not satisfy the patched kernel's foundation dependency. The reviewed four-package plan was the minimum compatible change: zero installations, four updates, zero removals.

| Package | Before | After | Reason |
| --- | --- | --- | --- |
| symfony/http-kernel | 8.1.11 | 8.1.12 | CVE-2026-133743 / PKSA-k1tg-4k6j-w4xf |
| symfony/mailer | 8.1.10 | 8.1.12 | CVE-2026-133751 / PKSA-vqxj-j8fm-1q3k; CVE-2026-133755 / PKSA-9r8k-3vgs-8f3v |
| symfony/routing | 8.1.11 | 8.1.12 | CVE-2026-133746 / PKSA-pbtx-4qgh-mmkh; CVE-2026-133754 / PKSA-2vy6-qchn-f13r |
| symfony/http-foundation | 8.1.11 | 8.1.12 | Strictly necessary kernel dependency (^8.1.12), not an unrelated upgrade |

Primary notices: [kernel](https://symfony.com/cve-2026-133743), [mailer 133751](https://symfony.com/cve-2026-133751), [mailer 133755](https://symfony.com/cve-2026-133755), [routing 133746](https://symfony.com/cve-2026-133746), [routing 133754](https://symfony.com/cve-2026-133754). Live Composer advisory metadata and dependency resolution established the patch result; no advisory suppression or platform bypass.

Executed the exact targeted update with --minimal-changes --no-scripts --no-interaction and explicit :8.1.12 constraints for these four packages. No unrestricted update. Composer generated autoload files; these Symfony patches add no Laravel package provider requiring discovery. composer.json remains byte-identical to task start.

## Quality evidence and limits

| Gate | Independent audit baseline | Correction result |
| --- | --- | --- |
| Composer advisories | 5 | 0 after targeted update |
| Composer validation / platform | Passed | Passed; install --dry-run --no-scripts: nothing to change |
| Installed versus locked | 136 / 136 | 136 / 136; no version mismatches or extras |
| Pest default isolated SQLite | 49 tests / 63 assertions | 49 tests / 63 assertions passed |
| PHPStan level 5 | 0 errors | 0 errors |
| Pint check-only | Passed | Passed; no application PHP formatter writes |
| Synthetic export regressions | 88 checks | 176 passed; file symlink creation unavailable on this Windows host |
| CI syntax/security | Local checks | Existing Symfony YAML parser passes; full action SHA pins, minimal permissions, SQLite settings and security gate reviewed |
| Requirements | 112 | 100 URS + 12 NFR, exact wording; 21 decision IDs retained |
| Documentation | Links/anchors and bounded diagrams | 40 Markdown documents: 846 local links / 188 anchors pass; ten diagrams receive bounded structural checks, two JSON examples parse; no renderer certification |
| Whitespace | Passed | git diff --check and separate new-file whitespace checks required for final snapshot |
| Final export | Stale | Final member/byte/credential-policy verification and counts/hash in handoff |

Local test commands ran under explicit process-only SQLite :memory: settings, array cache/session, non-network mail/broadcast and approval=no; no cached configuration was allowed. Private profiles were not edited and PostgreSQL was not contacted. Pest/PHPStan/YAML reads required execution outside the sandbox's PHP file-read boundary; this was an execution-permission limitation, not a failing application gate.

No Mermaid renderer/actionlint is installed; no dependency was added for validation. Structural checks do not substitute for a full Mermaid render or hosted GitHub Actions run.

## Source and design preservation

Original URS v1.0 Draft: 17,144 bytes; SHA-256 **DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B**. It remains an unchanged private attachment with no issue date or signed joint approval. Repository URS.md stays empty. Controlled addendum, five accepted ADRs, independent audit, application PHP/configuration, tests, PostgreSQL guards/profiles and prior unrelated developer work remain unchanged from the task-start snapshot.

The proposed architecture retains nine conditional modules, provider-neutral face recognition, accepted Sanctum/API-first direction and shared PostgreSQL tenancy. Q-05 is the custom guest-plus-registered direction, not browser bearer tokens; unresolved ADR-004 membership wording and authorized-link semantics remain gated. Q-10 interprets Python as a benchmark candidate/optional boundary pending joint approval; AWS versus commercially licensed self-hosted Python evaluation has not run and no production provider is selected.

## Task file inventory

Updated in this correction task:

- composer.lock; .gitignore; .github/workflows/ci.yml.
- scripts/export-source.ps1; scripts/source-export-policy.ps1; scripts/test-source-export.ps1.
- docs/architecture/api-standards.md; docs/architecture/database-design.md; docs/architecture/security.md; docs/architecture/system-overview.md.
- docs/integrations/README.md; docs/modules/README.md.
- docs/requirements/business-workflows.md; docs/requirements/decision-register.md; docs/requirements/owner-decision-review.md.
- docs/development/implementation-roadmap.md; docs/development/source-export-security.md; docs/development/quality-gates.md.

Created: scripts/check-source-security.ps1 and this register. Regenerated ignored pixera-source.zip; preserved the previous sanitized archive as pixera-source-before-phase-0.8.zip (SHA-256 BE73554482A8A0C141905806E0BE4470ECFF0BD9320253F4A8BDA76C54F69670). Generated vendor/autoload metadata changed through Composer. Existing dirty/untracked files from earlier phases remain present; the overall Git diff includes that prior work and is not this task's change inventory.

## Independent re-audit and approval checklist

All boxes are pending; this author does not certify independent acceptance.

- [ ] Independently compare the unchanged audit and task-start preservation evidence.
- [ ] Recheck current Composer advisory feed, four-package lock delta and 136-package consistency.
- [ ] Reproduce tracked-but-ignored source rejection and all 176 synthetic checks; exercise file symlinks on a capable host.
- [ ] Review callback correlation, stable historical attribution, unique shared allowance concurrency and 134 single-owner API operations; implement/test only after approvals.
- [ ] Review asynchronous status authorization and revocation semantics, including the nine supporting proposals.
- [ ] Approve private canonical URS retention location/custodian, verify Richa/Brijesh access and record actual joint decisions.
- [ ] Verify original checksum, 112 verbatim requirements, unchanged ADRs/addendum and all 21 status records.
- [ ] Inspect final source ZIP members and handoff SHA-256; assess heuristic and historical-exposure limitations.
- [ ] Render Mermaid diagrams, run hosted CI and verify actual agent instruction loading separately.
- [ ] Complete explicitly authorized PostgreSQL live verification before database-dependent implementation/testing; keep approval=no meanwhile.
- [ ] Resolve or explicitly gate Q-05/ADR-004, gallery links, Q-10, permissions, consent/retention, NFR/backup/recovery targets, tooling and ten deferred decisions before each affected milestone.

**Closure recommendation:** accept this as a correction handoff for independent re-audit. Preserve conditional/provisional architecture and owner gates. Do not begin Phase 1, declare joint approval, or treat planned business/provider/database tests as executed.

## Second correction round — 2026-11-28

**Current round status: PHASE 0.8 — FINAL TARGETED CORRECTIONS COMPLETE, PENDING INDEPENDENT VERIFICATION.**

This section supplements the original round above; it does not rewrite the original audit or independent verification. Scope is FA-004/FA-010/V-001/V-002 only. Architecture reconciliation, dependency patches and business decisions are not repeated or approved.

### Captured baseline and exact reproductions

Started on richa with a **clean working tree**, unlike the preceding audit's dirty baseline. Captured **159 file hashes**: 152 tracked source files, two private profiles, four existing local archives and the private original URS. Existing developer progress was already present in this snapshot; no branch/history change performed here. The tracked source gate now checks 152 rather than the historical 120 because earlier source files were already committed before this task, not because this task staged files.

| Exact independent case | Before changing policy | After correction |
| --- | --- | --- |
| Multiline JSON password value | Shared policy accepted; actual checker accepted; actual exporter published a disposable synthetic ZIP | Shared policy rejects; actual default/tracked checkers and exporter exit nonzero; rejected fixture ZIP not published |
| xPaSsWoRdValue synthetic assignment | Shared policy accepted | Shared policy and actual checker/exporter reject |
| PHP 'password' => 'required|string' validation | Shared policy rejected; actual checker/exporter rejected | Shared policy and actual default/tracked checkers/exporter accept legitimate fixture and publish its synthetic ZIP |

Only disposable fixtures were used. No real credential was supplied or printed. Child-process diagnostics are asserted not to contain the generated synthetic credential. Root causes: horizontal-only separator whitespace and camel normalization that split the password keyword (V-001); treating every password scalar as a credential without recognizing validation syntax (V-002).

### Targeted correction register

| ID / original severity | Correction and changed evidence | Regression evidence | Current status, limits and independent requirement |
| --- | --- | --- | --- |
| FA-004 / Medium | Shared policy adds structural JSON inspection, preserved-spelling key classification, bounded multiline assignment/default detection and narrow validation recognition. | Exact unknown bare, JSON/mixed-case and adjacent-credential cases reject; actual entry-point exit/publication checks pass. | IMPLEMENTED — PENDING INDEPENDENT VERIFICATION. Heuristic/non-JSON semantic limits remain; no application security implementation asserted. |
| FA-010 / Low | Existing regression script retains its original 176 checks and adds 154 targeted checks, including child-process execution and resource/error boundaries. | **330 passed**. Parent junction tested; file-symlink creation unavailable on this host. | IMPLEMENTED — PENDING INDEPENDENT VERIFICATION. Re-run on a symlink-capable host/hosted CI; unavailable is not passed. |
| V-001 / Medium | JSON recursion inspects multiline/nested/escaped keys and decoded values; case handling cannot split the original password keyword; fallback handles fragments/newlines without consuming an empty dotenv field's next setting. | Malformed/duplicate JSON, encoding/depth/node/size limits fail; original bypasses and unsafe multiline env defaults reject in policy and actual scripts. | IMPLEMENTED — PENDING INDEPENDENT VERIFICATION. Reproduce with independent random values, verify time/resource bounds and absence of format fall-through. |
| V-002 / Low | Recognize full supported PHP validation declarations, arrays and Password rule objects without exempting PHP paths or password keys. | Original string, supported arrays/objects, references and non-secret declarations pass; JSON/env equivalents and hardcoded literals beside/inside rules reject. | IMPLEMENTED — PENDING INDEPENDENT VERIFICATION. Custom/unsupported rule syntax may need review; no full PHP parser or exhaustive secret guarantee. |

FA-004/V-001 and FA-010 coverage concern related evidence; do not count their labels as four independent vulnerabilities. No author declares this correction independently verified. Earlier independent PARTIALLY VERIFIED statuses remain accurate historical evidence.

### Implementation and security boundaries

Changed exactly:

- scripts/source-export-policy.ps1.
- scripts/test-source-export.ps1.
- docs/development/source-export-security.md.
- docs/development/quality-gates.md.
- docs/development/foundation-audit-corrections.md (this appended round).

The checker/exporter entry points, .gitignore and CI workflow need no changes because both tools and CI already call the shared policy. The original test blocks are unchanged; new fixture construction is dynamic to keep synthetic data distinct from source declarations, not a value-based bypass. No new source files or dependencies were introduced.

JSON/text limits, validation grammar and remaining false-positive/false-negative limits are detailed in [source-export security](source-export-security.md#final-targeted-scanner-correction-round--2026-11-28). Recognized JSON files fail malformed parsing; non-JSON fragments still receive fallback scanning. Existing signatures, private-value checks, sanitized templates, registry/key/URL exclusions and path/link guards remain active. No broader path-handling defect was demonstrated; path behavior was reviewed and tested without OS changes.

### Local verification — correction author evidence

| Gate | Actual result |
| --- | --- |
| Original and expanded synthetic suite | **330 passed**, including 14 actual child-process integration scenarios |
| Exact independent V-001/V-002 reproduction script | Before/after results above independently executed in disposable fixtures |
| Current and tracked source security | **152 / 152 passed**; no source/index files added by this task |
| PowerShell / CI syntax | Scripts parse; existing Symfony YAML parser and **11 bash -n blocks** pass; pins/read-only permissions/SQLite settings preserved |
| Composer validation/platform/audit | Passed; **zero advisories**, no new dependency advisory and no package update |
| Installed versus locked | **136 / 136**, zero version/source-reference mismatches |
| Pest / PHPStan / Pint | **49 tests / 63 assertions passed; zero level-5 errors; check-only Pint passed** |
| Requirement/API/decision preservation | **112** exact original requirement bodies; **134** unique proposed method/path pairs with single owners; **21** decisions = 11 selected + ten deferred |
| Documentation/whitespace | Local links/anchors, complete task diff and new/untracked whitespace checked before handoff |
| PostgreSQL / hosted CI / full Mermaid render | Not executed; PostgreSQL prohibited/deferred, hosted execution and renderer not claimed |

Tests use explicit process-only SQLite in-memory/non-network settings and an ephemeral testing key; stored APP_KEY/private profiles are unchanged. Application checks exercise the skeleton and safety foundation, not business acceptance. The earlier audit and verification report are preserved byte-for-byte.

### Archive and remaining gates

The previous final source ZIP with SHA-256 **7ADE90B2E22044C1C343963251508F2D4A11CF9CB2256E3E382D8AC9B12064FE** is preserved as **pixera-source-before-scanner-round2-20261128.zip**. Other prior archives remain unchanged. The replacement pixera-source.zip is generated after final source/doc edits and verified for exact selected members, bytes, forbidden paths/credential policy, safe unique names and expected CI/evidence files. Final count/placeholders/hash are reported in the handoff to avoid a self-referential archive hash. Quarantined legacy content is neither accessed nor used.

**Phase 1 remains NOT READY.** Preserve joint owner approval, Q-05/ADR-004/authorized-link reconciliation, shared URS publication/access, foundational permissions, Q-10 interpretation, privacy/provider decisions, PostgreSQL live verification/approval=no, hosted CI, actual AI instruction loading, frontend and module-specific gates, numerical/backup/recovery approvals and historical exposure risk. No unrelated business decision is settled.

### Focused independent verification checklist

- [ ] Confirm original audit/verification, URS/addendum/ADRs, Composer metadata, application/configuration/tests/guards and private profiles match the pre-task baseline.
- [ ] Reproduce multiline JSON, mixed-case fields and the exact legitimate Laravel validation example using fresh synthetic values.
- [ ] Independently challenge nested/escaped JSON, malformed/duplicate input, limits, newline defaults, adjacent credentials and supported/unsupported validation syntax.
- [ ] Run all 330 checks and verify default/tracked checker/exporter exit codes and rejected-output absence; do not assume a summary count proves detection.
- [ ] Exercise file symlinks on a safely capable host; preserve the Windows limitation until then.
- [ ] Recheck final ZIP inventory, member bytes and handoff SHA-256; confirm all older archives survived and no private material was included.
- [ ] Re-run applicable quality gates, inspect the five-file diff and preserve every outstanding owner/infrastructure gate.

**PHASE 0.8 — FINAL TARGETED CORRECTIONS COMPLETE, PENDING INDEPENDENT VERIFICATION.**
