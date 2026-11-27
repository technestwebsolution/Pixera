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
