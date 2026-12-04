# Pixera source-export security and Phase 0.7.4 closure

## Scope and closure status

Current correction evidence is in [foundation-audit-corrections.md](foundation-audit-corrections.md). The Phase 0.7.4 dates/counts below are historical, not current advisory results or later phase status.

**Phase 0.7.4 status: COMPLETE for the local security-foundation scope on 2026-11-25.** The owner explicitly approved the reviewed quarantine and ACL plan. The prior export hardening, 88 synthetic checks and CI security corrections were retained, not reimplemented. Existing developer work and accepted architecture are preserved. URS v1.0 Draft remains unchanged; Phase 0.4 analysis has not begun. PostgreSQL verification remains deferred and its private approval remains `no`; no database configuration, migrations, credentials or stored application key were changed.

The legacy archive was moved intact to `C:\Users\Admin\PixeraQuarantine\2026-11-25\storix.zip` and is absent from the checkout. Its SHA-256 remains `331ABF31D32457A59E2594E25F1C482ADF8BFA61BE6328AB14204260DCB57EE5`. The archive and `.env` now have protected Admin/SYSTEM-only ACLs. Original ACL descriptors and integrity hashes are preserved in protected `acl-rollback.json`; recovery instructions are preserved beside it in protected `rollback-instructions.txt`. Archive contents and credentials were not printed.

## Original audit findings and correction status

| Severity | Original count | Remaining open local findings |
| --- | --- | --- |
| Critical | 0 | 0 |
| High | 1 | 0 |
| Medium | 2 | 0 |
| Low | 1 | 0 |

| Finding | Correction and evidence |
| --- | --- |
| High: credential-bearing legacy archive | Quarantined outside the repository with verified restricted permissions and unchanged checksum. Not deleted or published. This resolves the identified local handling issue, not possible historical copies. |
| Medium: broad `.env` and archive ACLs | Removed inherited/broad Allow entries; explicit owner and SYSTEM FullControl only. Independent ACL checks passed for `.env`, both quarantine directories, archive and rollback record; protected recovery instructions were also checked. Environment content hash is unchanged. |
| Medium: registry credentials could bypass export scanning | Prior shared policy excludes private `.npmrc` files and rejects quoted/unquoted credential assignments in allowed files. All 88 synthetic regressions still pass. |
| Low: source export omitted CI workflow | Prior exact `.github/workflows/ci.yml` allow-list retained; final archive verification requires its presence. |

The advisory CI gate was also retained. Unfinished authentication, tenant policies and provider integrations were informational readiness gaps, not demonstrated vulnerabilities or completed features; they are not counted as resolved implementation work.

## Export policy

[export-source.ps1](../../scripts/export-source.ps1) exports current tracked and untracked non-ignored source, using the shared [source-export-policy.ps1](../../scripts/source-export-policy.ps1). It never stages, commits or overwrites an existing ZIP.

- Exclude `.npmrc` and `.npmrc.*` at any depth, private environments, credential/configuration files, Git metadata, vendor, node_modules, private keys, runtime databases and journals, dumps, logs, generated caches/builds and existing archives.
- Preserve only the two sanitized environment templates and required directory placeholders.
- Include exactly `.github/workflows/ci.yml`; other GitHub files are not broadly allowed.
- Reject registry credential assignments in otherwise allowed files, including quoted/unquoted npm auth values, npm/Yarn token fields and credential-bearing HTTP/database URLs. Empty values and explicit placeholder/environment references are not credentials; private registry configuration files remain excluded regardless of contents.
- Compare source and ZIP members against known local secret values in memory, without printing values. Reject key/token signatures and populated credential fields in sanitized templates. Read the completed ZIP back, reapply policy and compare each selected source/member SHA-256 before publication.

Run from the checkout root:

```powershell
pwsh -NoProfile -File scripts/test-source-export.ps1
pwsh -NoProfile -File scripts/export-source.ps1
```

The default output is `pixera-source.zip`. Existing `storix-source.zip` remains untouched. The regression script uses only synthetic strings and isolated temporary Git repositories; it tests quoted/unquoted credentials, keys, private files, caches/databases/archives, template handling, workflow inclusion and refusal to publish a contaminated export. It creates no commits and installs no dependencies. It does not load real environments. All synthetic temporary fixtures are removed only after their resolved paths are verified within the intended temporary directory.

Secret scanning is defense in depth, not proof against unknown encodings, encrypted secrets, unusual formats or intentional evasion. Review the resulting archive before sharing. Source ZIPs are unencrypted and need appropriate handling even after these checks.

## Approved and verified ACLs

Before correction, `.env` and `storix.zip` inherited `Authenticated Users: Modify` and `Users: ReadAndExecute`, in addition to Administrators/SYSTEM permissions. The approved restriction is now applied:

| Target | Verified explicit permissions |
| --- | --- |
| `D:\Technest web solution\Storix\.env` | Current owner `DESKTOP-9KJA6GA\Admin` (SID `S-1-5-21-299705543-1986034630-2863444974-1001`): FullControl; SYSTEM (`S-1-5-18`): FullControl. Disable inheritance and remove every other ACE. Preserve file contents. |
| Legacy archive before and after moving | Same two explicit FullControl Allow entries, inheritance disabled. No contents changed. |
| `C:\Users\Admin\PixeraQuarantine` and `2026-11-25` child | Same principals and rights, inheritance from outside disabled; ObjectInherit/ContainerInherit only for those two principals. |
| Protected `acl-rollback.json` record | Same two explicit FullControl Allow entries. Contains original security descriptors, expected paths and integrity hashes; no passwords or archive contents. |

No additional application identity was required for the verified local PHP process. PHP could read `.env`, and Laravel configuration bootstrapped successfully with process-level SQLite isolation after the change. Another runtime identity requires an explicit permissions review before deployment. Administrator/SYSTEM privilege can override ordinary ACL protection; these changes do not isolate the whole checkout or replace a trusted local operating system.

## Review, apply and rollback commands

[quarantine-legacy-archive.ps1](../../scripts/quarantine-legacy-archive.ps1) defaults to read-only `Plan`. It verifies the expected checkout, refuses existing quarantine/occupied destination paths and linked source files, saves original ACLs before changing existing files, restricts/verifies permissions, moves only the named archive, and verifies archive and environment hashes. **Apply completed successfully under the owner's approval; Rollback has not been executed.** Original descriptor records were parsed and checked without restoring the old permissions.

Read-only review:

```powershell
Set-Location -LiteralPath 'D:\Technest web solution\Storix'
pwsh -NoProfile -File 'D:\Technest web solution\Storix\scripts\quarantine-legacy-archive.ps1' -Mode Plan
```

Historical approved Apply command, already completed. **Do not rerun against the existing quarantine root:**

```powershell
pwsh -NoProfile -File 'D:\Technest web solution\Storix\scripts\quarantine-legacy-archive.ps1' -Mode Apply
```

Verified destination:

```text
C:\Users\Admin\PixeraQuarantine\2026-11-25\storix.zip
```

Verified protected rollback record:

```text
C:\Users\Admin\PixeraQuarantine\2026-11-25\acl-rollback.json
```

Protected recovery instructions are at `C:\Users\Admin\PixeraQuarantine\2026-11-25\rollback-instructions.txt`. If rollback is separately approved, execute:

```powershell
pwsh -NoProfile -File 'D:\Technest web solution\Storix\scripts\quarantine-legacy-archive.ps1' -Mode Rollback
```

Rollback verifies expected paths/hash, refuses to overwrite an occupied source, moves the same archive back and restores the original `.env`/archive ACLs from the protected record. It does not overwrite `.env` contents or delete archives, records or directories. **Rollback reinstates the original broad permissions**; use only for an approved recovery. Any partial operation or unexpected error requires inspection before retrying. If preparation fails before the record exists, existing file ACLs and archive location have not yet been changed.

## CI security gates

[ci.yml](../../.github/workflows/ci.yml) now runs `composer --no-cache audit --locked --no-interaction` and the synthetic export checks. Advisory checking fails the job on a nonzero Composer result; it does not update dependencies or add ignores. The existing read-only token, action commit pins, private-file rejection and isolated SQLite settings remain intact.

The regression command uses the PowerShell already provided by the [GitHub Ubuntu 24.04 runner image](https://github.com/actions/runner-images/blob/main/images/ubuntu/Ubuntu2404-Readme.md); no project dependency is installed. [Composer audit documentation](https://getcomposer.org/doc/03-cli.md#audit) describes advisory behavior. Hosted execution remains pending an independently authorized future commit/push.

## Local verification — 2026-11-25

| Check | Result |
| --- | --- |
| Pest / isolated SQLite | 49 passed, 63 assertions. |
| PHPStan level 5 | Passed, zero errors. |
| Pint check-only | Passed; no PHP changes or formatter writes. |
| Composer validation and locked audit | Passed; zero advisories and zero abandoned packages reported. No dependency changes. |
| Synthetic export regressions | 88 checks passed, including full synthetic ZIP creation and rejection before publication. |
| Source secret checks | 138 current tracked/untracked source files checked against known private credential values; no matches. Export candidates also passed the shared content policy. No secret values printed. |
| PowerShell / CI syntax | PowerShell scripts parsed; workflow YAML and all 11 Bash blocks passed validation. |
| Documentation / whitespace | Local Markdown links and `git diff --check` verified again after final documentation changes. |
| ACL/quarantine operation | Approved Apply passed. Independent ACL/ownership/integrity checks passed; original descriptors and protected recovery instructions retained. Rollback not executed. |
| Laravel configuration access | Owner PHP process could read `.env`; Laravel configuration bootstrap passed under isolated SQLite settings. |
| Private configuration and guards | Private files remain ignored/untracked; PostgreSQL approval remains `no`. Content hashes of environments, URS, testing guards, database configuration and dependency manifests/lock remain unchanged. |

The sanitized archive is regenerated after these documentation changes. Final member counts and SHA-256 are reported by the exporter and task handoff. The prior sanitized snapshot is retained under a separate backup ZIP name; no previous archive is deleted. The final archive includes this documentation snapshot; later source changes require another export.

## Security requirements for future implementation

These are security gates for future work, not evidence of implemented business features or a Phase 0.4 URS analysis. Follow the accepted architecture and separately approved requirements.

- **Authentication:** implement and test the selected Sanctum browser/token flow, secure login/logout, request validation and bounded rate limits. Use CSRF protection for cookie-authenticated mutations, explicit CORS origins, HTTPS cookies and deliberate token abilities/expiry/revocation. Production debug must be off; avoid exposing exception details or logging credentials.
- **Multi-tenancy:** enforce membership-verified active agency context, fail closed when it is missing or unauthorized, and scope repositories, relationships, constraints, queues, cache keys, reports and media. Multiple agency memberships never authorize arbitrary agency IDs. Require negative cross-tenant reads/writes and worker-context tests. See [ADR-004](../architecture/decisions/ADR-004-shared-database-multi-tenancy.md).
- **Authorization and private media:** backend policies must enforce identity, membership, role and resource ownership. Frontend permissions are not an authority. Review upload validation, private storage, authorized/revocable gallery access and redacted audit records before release. Test denied access and sensitive serialization; do not expose raw Eloquent fields indiscriminately.
- **Face recognition:** retain provider-neutral contracts and complete the approved comparative benchmark before any production provider choice. Establish approved consent, authorized-gallery scope, retention/deletion, protected biometric storage and access logging before real-face processing. Do not claim benchmark completion. See [ADR-005](../architecture/decisions/ADR-005-face-recognition-provider-benchmark.md).

## Remaining risks

- The identified local audit corrections are resolved. Quarantine does not revoke a previously copied credential/application key; historical external disclosure has not been established or ruled out. No rotation was performed or authorized; suspected prior disclosure requires a separate reviewed response.
- Live PostgreSQL identity/TLS/role/ownership/membership/denied-connection verification, its smoke test and migrations remain deferred. `PGSQL_TEST_APPROVED=no` is intact. SQLite/CI/export checks do not establish PostgreSQL compatibility or live isolation.
- Hosted GitHub Actions execution, production deployment/runtime identities, HTTP penetration testing and exhaustive historical secret scanning were not verified. No commit/push/merge was performed.
- Authentication, tenant authorization, secure galleries and face-recognition functionality remain future implementation/testing work. Foundation completion is not production-security certification.
- **Ready to begin Phase 0.4 URS analysis when requested:** the supplied URS v1.0 Draft is available and unchanged. PostgreSQL credentials are not a prerequisite for document analysis. No URS analysis or next phase began during closure.

## Phase 0.8 correction policy — Git, CI and source exports

The shared policy in [source-export-policy.ps1](../../scripts/source-export-policy.ps1) now separates export inclusion from source-control safety. [check-source-security.ps1](../../scripts/check-source-security.ps1) checks current source by default; CI uses -TrackedOnly to enumerate the index without ignore exclusions. A tracked private file is rejected even if a new .gitignore rule would hide its untracked counterpart. No tracked file or Git history is automatically deleted.

Private environments, registry variants, MCP/private auth files, keys, runtime databases/dumps, logs, caches, archives and linked source paths are denied. The only reviewed public root exceptions are the existing .npmrc (unique ignore-scripts/audit boolean options only) and .agents/mcp_config.json (the exact local PHP artisan Boost command, no env/remote/extra fields). They are still excluded from source exports. Root sanitized environment templates remain allowed with empty/null sensitive fields. Any broader exception requires explicit policy review, not a renamed private file.

The scanner checks known local values in memory, key/token headers, credentials in URLs, registry fields, and quoted/unquoted literal secret assignments including unfamiliar/case-varied password names. Dynamic environment/config references, class references, casts/types and narrowly reviewed synthetic/ephemeral source constructs remain legitimate source. Placeholder handling does not authorize populated sanitized environment credentials. Errors identify paths/field names only; they never print values.

Run current source checks plus the existing synthetic suite before external sharing. CI has a new checkout-level tracked source gate in addition to synthetic regressions; CI failure cannot revoke credentials already pushed, so inspect/staged-source review before publication remains essential. The local checker examines working-tree bytes, not every historic/index/dangling object.

### Scanner and platform limitations

This is heuristic defense in depth, not a semantic parser, secret manager or proof that all secrets are absent. Simple literal defaults in env/config/getenv calls are checked; complex nested expressions, encoded/concatenated/encrypted values, unconventional field names/grammars, binary formats and non-root secret stores need separate review. Reparse-point file/ancestor checks are not forensic detection of every filesystem hardlink or protection against an adversary racing source changes. Keep the checkout trusted and quiescent during export.

The expanded suite tests unknown quoted/unquoted/case-varied fields, registry fields, credential URLs, nested private paths, templates/legitimate references, actual environment-value loading, tracked-but-ignored private files, existing-output preservation, bad destinations and directory/file link guards. File symlink creation may be unavailable under Windows host privilege; report that limitation explicitly instead of counting a pass. Linux hosted execution remains independently required.

The exporter still refuses overwrite, validates source containment, hashes selected bytes, rereads/scans ZIP contents and publishes only after count/hash checks. Previous sanitized archives are preserved under distinct ignored names. The original quarantined Storix archive is never used as input or opened; quarantine does not revoke possible historical copies or authorize rotation/rollback.

### Shared original-source boundary

The [controlled URS retention process](../requirements/decision-register.md#secure-shared-source-retention-and-approval-process--fa-009) requires an approved private shared store, authenticated access for Richa/Brijesh, checksum verification and recorded actual approval. No original private attachment or shared-store URL is automatically copied into Git or ZIPs. Canonical publication/access verification remains pending, as do joint/source/ADR/privacy decisions.

Actual correction checks, final archive count and re-audit requirements are recorded in the [correction register](foundation-audit-corrections.md); the final archive SHA-256 is reported in the handoff to avoid embedding an archive's own hash in its contents. No Phase 1, provider, PostgreSQL or hosted-CI approval follows from a local scan.

## Final targeted scanner correction round — 2026-11-28

The original [independent verification](foundation-audit-verification.md) remains unchanged. V-001/V-002 and related FA-004/FA-010 are corrected in the shared policy and tested locally; **independent verification of this round is PENDING**. See the [second correction round](foundation-audit-corrections.md#second-correction-round--2026-11-28). Historical results above remain dated evidence.

### Format-aware JSON and bounded fallback

Complete .json files and composer.lock must parse as UTF-8 JSON. The policy also parses complete object/array JSON supplied as other text, so key/value newlines, nesting, escaped property names and decoded string values are inspected structurally. Duplicate properties, malformed declared JSON, invalid UTF-8 in recognized text files and excessive depth fail closed. JSON scalar values under sensitive keys and sensitive array entries are checked; field declarations such as a schema's required password field/type do not become credentials merely by naming the field. Decoded known private values, credential URLs and provider/key signatures remain checked.

Non-JSON code, configuration fragments and documentation still pass through bounded assignment/registry/default-value detection; a failed parse of a fragment does not skip fallback scanning. A malformed .json file cannot choose that fallback. Key detection checks canonical original spelling before camel-boundary token recognition; xPaSsWoRdValue, snake_case, camelCase, PascalCase and uppercase variants cannot evade the password keyword by normalization. PHP :: is distinguished from a colon assignment. Multiline colon/arrow assignments, PHP variable assignments and simple env/config/getenv literal fallbacks are handled; dotenv equals assignments stay line-bound so an empty password cannot consume the next setting.

Per file the scan limit is **16 MiB**. JSON maximum nesting is **64**, with **50,000 nodes** per traversal. Assignment/registry/default and validation-array regex operations have a **two-second timeout**; failure/timeout rejects the file. Validation strings/objects are limited to **512 characters**, array bodies to **4,096**. Larger/unsupported cases require review; limits are fail-closed resource controls, not proof of exhaustive recognition. Existing small linear signature checks remain in use. No parser package or dependency was installed.

### Narrow Laravel validation recognition

For PHP => declarations on password, password_confirmation and current_password fields, complete recognized validation strings are accepted: bounded pipelines of the explicit required/bail/sometimes/nullable/present/string/confirmed/ascii/current_password, numeric min/max/between and same/different-password forms. The exact independent required|string example passes. Corresponding arrays accept only recognized rule entries, direct variable references or the supported Password::defaults()/min(number) objects and letters/mixedCase/numbers/symbols/uncompromised chains. Qualified Illuminate validation Password classes are recognized. Unknown literal entries, malformed password-rule expressions and partial known-rule prefixes with an appended credential are rejected.

This is syntax recognition, not an application-directory, Request-file or password-key exemption. The same text used as a JSON credential or dotenv password remains rejected. A hardcoded synthetic credential beside a legitimate rule is still rejected by both real script entry points. Existing type/cast metadata, empty/null templates, approved placeholders and environment/configuration references retain their narrow handling. No new synthetic credential-value whitelist was added; test values are generated dynamically.

Custom rules, closures, aliases, complex expressions, PHP semantics and every possible secret representation are not fully parsed. A credential deliberately equal to recognized declaration/cast syntax can be semantically ambiguous; manual review remains necessary. Binary assets/unknown encodings, complex concatenation, non-root stores, history/index objects, filesystem hardlinks and racing changes retain the earlier limitations. Reviewed source and a quiescent checkout remain prerequisites.

### Regression and handoff evidence

The suite now passes **330 checks**: all **176 prior checks retained**, plus **154** targeted additions. These cover original reproductions, single/multiline/nested/escaped JSON, key cases, numeric/array credentials, malformed/duplicate JSON, invalid encoding/depth/node/size limits, validation strings/arrays/objects, non-secret declarations, adjacent credentials and multiline unsafe defaults.

Fourteen disposable integration scenarios run the real current-source checker, tracked-only checker and exporter as child processes. They assert success/nonzero failure, value-withheld output and publication only for accepted fixtures. Prior private-file exclusions, narrow CI allow-list, output preservation and linked-parent rejection remain tested. Windows parent junction rejection passes; file-symlink creation remains unavailable under host privilege and is not counted as verified. No OS privilege/security setting was changed.

The refreshed pixera-source.zip is generated only after final documentation changes. The previous 7ADE90B2E22044C1C343963251508F2D4A11CF9CB2256E3E382D8AC9B12064FE snapshot is preserved as pixera-source-before-scanner-round2-20261128.zip; all other backup ZIPs remain untouched. Final member counts and SHA-256 are provided in the handoff rather than embedding an archive's own hash inside it. The archive includes the unchanged independent verification report as historical evidence, not as certification of this correction round.

Phase 1 remains **NOT READY**. Joint approvals, Q-05/ADR-004 and authorized links, shared URS access, permissions, Q-10/privacy/provider policies, PostgreSQL approval=no, hosted CI, other agents' instruction loading, applicable frontend/module gates and historical exposure risk remain unchanged.

## Phase 1 source declaration corrections (2026-12-04)

This follow-up addresses the implemented authentication source that did not exist during the original 330-check foundation baseline. It preserves that history and does not label this patch independently verified.

The shared policy now requires complete matching quoted keys and avoids treating fragments of route strings or Vue attribute values as assignment keys. Literal scalar scanning distinguishes dynamic function/constructor/property/callback expressions and computed source strings from literal credentials; env/config/getenv literal-default checks remain. Password validation arrays are parsed using a bounded 4,098-character delimiter/quote scan, including nested rule calls and closures. Individual assignments inside/alongside the declaration are still scanned. Malformed/unrecognized arrays fail closed.

Public validation text is accepted only in identified source contexts, including password/token error presentation and known lifecycle labels. Redaction markers, nullable PHP parameter defaults, the implemented token-purpose enum values and explicit password-broker metadata are not treated as literal secrets. JSON is structurally inspected first, so validation-looking text under a JSON credential field remains rejected. These classifications are source semantics, not a general password-key or PHP-file exception.

Tests may contain explicitly labelled public synthetic vectors: values beginning with the reserved synthetic marker and a limited alphanumeric/space/hyphen form, whitespace-only vectors, and the existing short/wrong/different credential negatives. Unmarked credential literals in tests remain rejected; the marker does not authorize actual credentials. Two existing employee test-password labels were made explicitly synthetic without weakening assertions, byte-preservation behavior or runtime gates. Known private values meeting the existing eight-character raw-scan threshold are checked **before** every convention and are rejected even when labelled synthetic. Short or transformed values require the existing heuristic and human review; this is not proof that all secrets are absent. Real credentials must never be disguised as fixtures or placeholders.

This remains a heuristic scanner. It does not perform full PHP/JavaScript AST or data-flow analysis, evaluate arbitrary calls/concatenations, or prove that every unknown secret is absent. A secret concealed in a computed expression or falsely labelled public fixture needs human review; the known-private-value scan and provider/key/URL signatures remain independent checks. Existing file allow-lists, registry protection, strict JSON limits, fail-closed I/O/timeout handling, tracked-but-ignored checks and reparse-point containment remain intact.

Final regression result: **408 passed**, including all earlier 330 cases, 22 additional direct checks and eight additional real checker/exporter cases with their diagnostic/exit/archive-publication assertions. Tests reject an unmarked credential beside a legitimate closure rule, hardcoded application credentials, unmarked test credentials and validation-looking JSON credentials; they also verify that known-private-value detection overrides synthetic markers. Only disposable fixtures are exported. The project's existing sanitized ZIP and legacy quarantine were not opened or regenerated.

Current source: **354 files passed**; tracked inventory: **353 files passed**. Windows junction checks pass. File-symlink execution remains NOT VERIFIED because host privileges do not allow creation; no OS security setting was changed. Linux hosted CI and independent review remain pending. Re-run these gates after future source changes.
