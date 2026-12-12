# Pixera agency administration and team management

Date: 2026-12-03. Branch: richa; starting HEAD: 642a1e0, clean working tree. Richa implements this owner-authorized milestone; Antigravity independent review and final acceptance remain pending.

## Authority and scope

The owner's current request approves direct employee creation and invitations, customizable agency roles, four default templates, full agency settings, private logos, PostgreSQL persistence and the existing monochrome design. [Approval history](foundation-approval.md#agency-administration-and-team-management-amendment--2026-12-03), [decision amendment](../requirements/decision-register.md#owner-authorized-agency-administration-milestone--2026-12-03), [plan](phase-1-implementation-plan.md#agency-administration-implementation-milestone--2026-12-03) and [readiness](phase-1-readiness-checklist.md#agency-administration-operational-checkpoint--2026-12-03) retain earlier decisions.

The original URS v1.0 Draft SHA256 remains DDB3BA0FE7683B9152CF1D9BE4B405D9136A8413DFA41F49DFC83CA3E8A8AA7B. Original wording, accepted ADRs, historical proposed API inventory and deferred business decisions are unchanged. This extends M01 agency-member administration; it does not implement Workforce payroll/assignments, galleries, finance or other business modules.

The owner reports all ten prior registration/login/dashboard/refresh/logout/mobile checks passed. This is owner-reported manual acceptance, not independent automated browser evidence or complete Phase 1 acceptance.

## Actual behavior

- Current global identity, explicit agency selection, native Sanctum sessions, CSRF, revalidation and logout are preserved. New pending identities cannot sign in or be activated through an ordinary administrator status update.
- Settings include studio name, private logo, distinct agency contact email/phone, address, IANA timezone and a supported currency preference. Currency does not convert financial records. Existing login email is never modified.
- Logos use the private local disk under agencies/{server-owned UUID}/logos with random names; PNG/JPEG/WebP only, 2 MB and maximum 4096x4096 dimensions. SVG and mismatched/executable content are rejected. Protected retrieval exposes no storage paths. Failed replacement preserves the old reference and attempts orphan cleanup; failed filesystem cleanup emits a non-sensitive warning for operator attention.
- Memberships retain multiple roles. Templates are customizable: Agency Admin initially receives all 14 implemented agency capabilities; Photographer, Videographer and Editor receive dashboard.view. No platform capability exists in this catalog.
- Role names retain the existing exact case-sensitive per-agency uniqueness convention. Unsupported permissions and foreign roles are rejected. Delegation cannot exceed the actor's current effective capabilities. Assigned or historically invitation-referenced roles cannot be deleted.
- Continuity means at least one active, ready membership with an active global identity holds the union of every currently implemented agency administration capability. It depends on effective permissions, not role names or the initial-admin marker. Multiple roles may supply that union. All supported role/member/invitation/settings mutations lock the same agency row, recheck actor permission inside the transaction and verify continuity before commit. Real PostgreSQL concurrent contention has not been tested.
- The trusted backend context supplies the tenant. Every administration API mutation additionally requires X-Pixera-Agency equal to that already-authorized context, rejecting stale forms after tenant switching with 409. The header cannot select or authorize a tenant. The frontend obtains it from GET /api/v1/me, never browser storage.
- Employee edits change only agency display name, agency phone and authorized role assignments. Membership activation/deactivation is agency-specific; global credentials and unrelated memberships are preserved. Search/status/role filters and bounded pagination use scoped eager-loaded queries.
- New-recipient direct creation and invitation creation both establish a pending identity with an unretained random password, suspended pending membership and scoped roles in one transaction. The intended employee must eventually choose their own password through approved activation. Email remains unverified. Existing identities are invited without creating membership or changing global identity.
- Invitations have immutable intended identity/agency bindings, secure hashed random tokens, configurable expiration (48-hour implementation default), pending/expired/accepted/revoked presentation and audited rotation/revocation. Ordinary responses never contain tokens, hashes, permission snapshots, session data or proof markers.
- Delivery uses the approved typed simulated-only boundary. Its immutable receipt echoes correlation/agency/purpose and simulated=true, never delivery, acceptance or proof. The recording fake is test-only. A failed simulation rolls back onboarding.
- **Invitation acceptance and employee activation remain unavailable.** No recipient-proof mechanism has been approved for this milestone. The separately proposed local CLI capable of revealing one-use onboarding links is pending; no usable secret is exposed, no acceptance endpoint is registered and production acceptance is not claimed. Consequently expiry/replay/identity-proof acceptance and concurrent acceptance tests remain gated, rather than faked.
- Audit records share the existing table, retaining actor, agency, target, event, timestamp and limited field-name/capability metadata. They contain no credentials or contact-value copies. Audit retrieval requires audit.view.

## Implemented API inventory

All routes are under /api/v1, use the existing web/session/CSRF stack and require Sanctum authentication, current eligible selected membership and the listed permission. UUID resources are constrained and queried inside the selected tenant. Foreign identifiers yield 404. Additional role delegation checks apply inside transactions.

| Methods and path | Permission |
| --- | --- |
| GET agency/settings | agency.settings.view |
| PATCH agency/settings | agency.settings.update |
| GET agency/logo | agency.settings.view |
| POST, DELETE agency/logo | agency.settings.update |
| GET employees; GET employees/{membership} | employees.view |
| POST employees | employees.create plus employees.invite and roles.assign |
| PATCH employees/{membership} | employees.update; roles.assign when changing roles |
| POST employees/{membership}/activate | employees.update; onboarding must be ready |
| POST employees/{membership}/deactivate | employees.deactivate |
| GET, POST invitations | employees.invite; creation also roles.assign |
| POST invitations/{invitation}/resend | employees.invite plus current roles.assign/delegation checks |
| POST invitations/{invitation}/revoke | employees.invite |
| GET roles; GET roles/{role}; GET permissions | roles.view |
| POST roles | roles.create plus permission-subset enforcement |
| PATCH roles/{role} | roles.update plus permission-subset enforcement |
| DELETE roles/{role} | roles.delete plus reference/continuity protection |
| GET agency/audit | audit.view |

These are 22 newly implemented administration operations, separately authorized from the historical 134-operation proposed inventory. Existing registration/session/me/agencies/context/dashboard routes remain intact. Permission metadata is an application-owned catalog; agency administrators cannot create executable permission keys.

## Frontend

Actual pages: /settings/agency, /employees, /employees/create, /employees/invitations, /roles and /roles/create. Server browser routes enforce the corresponding capability. The Vue sidebar shows implemented destinations only when the server reports their permission; unrelated planned modules remain disabled. No browser-side decision grants server access.

Settings support actual save/reset, upload/replacement/removal, backend field errors, local validation, loading and unsaved-change prompts. Employee screens expose list/search/filter/pagination, details/edit, pending creation, invitation status/resend/revoke and confirmation for sensitive status changes. Role forms expose only application-supported permissions, grouped checkboxes, selected counts and confirmation on modifications/deletion. Existing login/register layout and neutral tokens remain unchanged.

Forms suppress duplicate submits, use the native same-origin cookie/CSRF API client, never persist passwords/tokens and clear protected content on authentication/CSRF expiry. Settings-only users can restore their authorized workspace without dashboard permission. Role selection also requires roles.view in the current UI. Backend role delegation remains authoritative. Native Node tests exercise validation, state, multipart/CSRF, permission routing and safe API failures; they do not certify rendered modal/mobile interaction.

## Approved database operation and preservation

Owner response: **Approve backup, upgrade and local activation** for the exact target 127.0.0.1:5432 / storix / public.

Private backup: C:\Users\Admin\AppData\Local\Pixera\Backups\agency-admin-20261203-134816-41382f575ec04dd4a83234ef6312ac86\storix-before-agency-administration.dump

Backup SHA256: B6AE2460C64154DC64BAC2888F036D10D3352DBAEDDAAD7949D9E920A7C6022F, 55,310 bytes. The newly created backup directory has protected inheritance and only the current owner and SYSTEM allow entries. pg_restore --list accepted the archive. This verifies format, not an actual restore.

Executed successfully:
~~~powershell
php artisan migrate --database=pgsql --path=database/migrations/2026_12_03_150000_expand_agency_administration.php --no-interaction
php artisan identity:provision-role-templates --agency=01a23ba4-9f58-7f53-b2d3-6d2e8845f72c --upgrade-initial-admin
~~~

The incremental migration adds identity/onboarding state, agency preferences, template keys, richer audit fields and two invitation tables with composite tenant foreign keys. Previously executed migrations were not edited. Existing identities default active and memberships ready. Migration down deliberately refuses automatic data-bearing rollback. No account was created by this operational execution.

Template provisioning preserved existing role identity/assignments, created the other three defaults and explicitly added 13 management capabilities to the existing initial Agency Admin. Arbitrary customized roles are not overwritten. Repeating provisioning does not duplicate templates or silently re-grant removed permissions unless the explicit initial-admin-upgrade flag is supplied.

Read-only postflight verified original user, agency, membership and membership-role row fingerprints unchanged; four roles, effective initial-admin capability count 14, and all 12 new invitation-table constraints present. Only PIXERA_ADMINISTRATION_ENABLED=true changed in the private .env, as separately approved. The test profile, credentials, APP_KEY and PostgreSQL service settings were not changed.

Recovery arrangements: private RECOVERY.txt and verification.json accompany the backup. Prefer a reviewed forward fix. Restoration requires separate authorization, an independently approved empty recovery database and validation before cutover:
~~~powershell
& 'C:\Program Files\PostgreSQL\17\bin\pg_restore.exe' --no-owner --no-acl --dbname=<approved-empty-recovery-database> '<private-backup-path>'
~~~
Do not restore over the running database, run migrate:fresh/db:wipe or execute drops/truncation. No restoration or destructive rollback has been performed. Backup handling/retention remains an owner operational responsibility.

## Verification and limitations

Final executed results are recorded below after final checks. SQLite is always forced to :memory: with no DB URL before Laravel boots. Both profiles force runtime administration/onboarding flags off; new tests opt into administration only inside their guarded isolated test cases. RefreshDatabase remains opt-in. PostgreSQL safety-guard source is unchanged and PGSQL_TEST_APPROVED=no remains intact.

Browser-use and supported computer-use fallback both failed to start their helper with invalid-directory error 267. Therefore no new authenticated browser workflow, screenshot, console inspection, modal keyboard test or mobile visual certification is claimed. Owner-controlled acceptance is required. Existing prior ten checks remain owner-reported only.

PostgreSQL concurrency and constraint-violation tests remain gated: verify isolated service/TLS/role isolation and obtain applicable guarded test/write approval first. PostgreSQL metadata inspection and the approved live migration do not replace those tests. PHPStan configuration persistence remains deferred, with no recovery or bypass. Current local runtime uses the previously acknowledged privileged, non-TLS loopback connection; least-privilege/TLS deployment, real recipient proof/delivery, Antigravity review, hosted CI and remaining Phase 1/release gates remain open.

## Owner browser acceptance

1. Sign in privately at http://pixera.test/login and explicitly select the existing studio; confirm unchanged identity and dashboard.
2. Open /settings/agency. Save contact email/phone/address/timezone/currency and confirm login email is unchanged. Upload, replace and remove a valid logo; reject an SVG and oversized upload.
3. Open /roles. Confirm the four templates; create/edit an unused custom role, select only supported permissions, inspect assigned-member counts and delete only an unreferenced role.
4. Open /employees. Search/filter/page and inspect agency-only details. Create a synthetic pending employee; it must not be described as activated or allowed normal sign-in. Existing global identities must receive an invitation, not an implicit membership.
5. Open /employees/invitations. Create, resend and revoke a synthetic invitation. Confirm simulated delivery and pending identity-proof acceptance are stated clearly; no secret appears.
6. Change a ready membership's roles/status where appropriate. Attempt to deactivate the last administrator or remove its critical permissions; expect rejection and unchanged access. Do not use the pending account to claim successful activation.
7. With a suitably restricted test member only after approved activation, verify unauthorized settings/employees/roles/API access is refused. Check stale tabs after agency switching cannot write to another agency.
8. Confirm logout and direct post-logout access denial; check mobile navigation, table scrolling, focus, confirmation Escape/cancel and unsaved settings prompts.
9. Record actual results for Antigravity review; do not mark unavailable acceptance/delivery/concurrency as passed.

## Independent review handoff

Antigravity should review the complete task diff including new files: tenant scoping/composite constraints, principal/membership eligibility, delegation limits, row-lock ordering/continuity, pending identity handling, simulation-not-proof, token confidentiality, private logo failure cleanup, stale-context header validation, audit minimization and frontend CSRF/error handling. Re-run isolated tests and frontend build. Verify operational approval/backup and account-preservation evidence. Run guarded PostgreSQL contention/constraint tests only after their separate gate. Do not treat Codex's own implementation review as independent acceptance or complete Phase 1.


### Executed quality gates

| Check | Actual result |
| --- | --- |
| Complete isolated Pest suite | 349 passed, 891 assertions |
| Focused administration feature suite | 41 passed, 219 assertions |
| Pure simulated delivery suite | 10 passed, 28 assertions |
| Hostile inherited-activation probe | Full suite passed with runtime/admin/onboarding flags inherited true; database still explicitly in-memory SQLite |
| Frontend native Node suite | 43 passed, zero failed |
| Production build | Passed; 39 modules transformed; development previews excluded by the existing build boundary |
| PHP syntax | All module PHP files passed; newly added routes/migration exercised by isolated tests |
| Laravel Pint check-only | Passed after formatting task-owned files only |
| Composer strict validation | Passed |
| Composer platform requirements | Passed on PHP 8.5.13 |
| Composer locked advisory audit | Zero known advisories |
| Live route inventory | 29 versioned operations: seven existing plus 22 administration operations |
| HTTP availability/access | Login/register 200; anonymous settings/employees/roles APIs 401 |
| PostgreSQL | Approved incremental migration and template upgrade succeeded; read-only preservation/constraint metadata checks passed; guarded test suite NOT EXECUTED |
| Browser UI | NOT VERIFIED: both helpers failed with error 267; owner-controlled acceptance pending |
| Configured PHPStan | DEFERRED: original configuration absent; no recovery or bypass |
| Independent Antigravity review | PENDING |

All successful executed commands returned exit code 0. Initial synthetic fixture setup failures and an intermediate Pint check were corrected and rerun successfully; they are not retained as passing evidence. No application dependency or existing P1-01/P1-02 contract was changed.

## Final file inventory

Generated from the tracked/untracked task diff. The private .env has only its approved administration flag change; private backups are outside Git and are not included below.

### Modified (34)

- [.env.example](../../.env.example)
- [app/Modules/IdentityAndOrganizations/Actions/RegisterAgency.php](../../app/Modules/IdentityAndOrganizations/Actions/RegisterAgency.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/DashboardController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/DashboardController.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/IdentityController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/IdentityController.php)
- [app/Modules/IdentityAndOrganizations/Models/Agency.php](../../app/Modules/IdentityAndOrganizations/Models/Agency.php)
- [app/Modules/IdentityAndOrganizations/Models/AgencyMembership.php](../../app/Modules/IdentityAndOrganizations/Models/AgencyMembership.php)
- [app/Modules/IdentityAndOrganizations/Models/AgencyRole.php](../../app/Modules/IdentityAndOrganizations/Models/AgencyRole.php)
- [app/Modules/IdentityAndOrganizations/Models/IdentityAuditEvent.php](../../app/Modules/IdentityAndOrganizations/Models/IdentityAuditEvent.php)
- [app/Modules/IdentityAndOrganizations/Providers/IdentityServiceProvider.php](../../app/Modules/IdentityAndOrganizations/Providers/IdentityServiceProvider.php)
- [app/Modules/IdentityAndOrganizations/Repositories/EloquentAgencyWorkspace.php](../../app/Modules/IdentityAndOrganizations/Repositories/EloquentAgencyWorkspace.php)
- [app/Modules/IdentityAndOrganizations/Repositories/EloquentMembershipAccess.php](../../app/Modules/IdentityAndOrganizations/Repositories/EloquentMembershipAccess.php)
- [app/Modules/IdentityAndOrganizations/Routes/api.php](../../app/Modules/IdentityAndOrganizations/Routes/api.php)
- [app/Modules/IdentityAndOrganizations/Services/MemberSessions.php](../../app/Modules/IdentityAndOrganizations/Services/MemberSessions.php)
- [app/Modules/IdentityAndOrganizations/Services/PermissionCatalog.php](../../app/Modules/IdentityAndOrganizations/Services/PermissionCatalog.php)
- [bootstrap/app.php](../../bootstrap/app.php)
- [config/identity.php](../../config/identity.php)
- [docs/development/collaboration-workflow.md](../../docs/development/collaboration-workflow.md)
- [docs/development/foundation-approval.md](../../docs/development/foundation-approval.md)
- [docs/development/identity-runtime-activation.md](../../docs/development/identity-runtime-activation.md)
- [docs/development/phase-1-implementation-plan.md](../../docs/development/phase-1-implementation-plan.md)
- [docs/development/phase-1-readiness-checklist.md](../../docs/development/phase-1-readiness-checklist.md)
- [docs/development/quality-gates.md](../../docs/development/quality-gates.md)
- [docs/requirements/decision-register.md](../../docs/requirements/decision-register.md)
- [docs/testing/testing-strategy.md](../../docs/testing/testing-strategy.md)
- [phpunit.pgsql.xml](../../phpunit.pgsql.xml)
- [phpunit.xml](../../phpunit.xml)
- [resources/css/app.css](../../resources/css/app.css)
- [resources/js/App.vue](../../resources/js/App.vue)
- [resources/js/components/layout/NavigationItem.vue](../../resources/js/components/layout/NavigationItem.vue)
- [resources/js/composables/useIdentitySession.js](../../resources/js/composables/useIdentitySession.js)
- [resources/js/layouts/DashboardLayout.vue](../../resources/js/layouts/DashboardLayout.vue)
- [resources/js/services/identityApi.js](../../resources/js/services/identityApi.js)
- [routes/console.php](../../routes/console.php)
- [routes/web.php](../../routes/web.php)

### Created (48)

- [app/Modules/IdentityAndOrganizations/Actions/ManageAgencyRoles.php](../../app/Modules/IdentityAndOrganizations/Actions/ManageAgencyRoles.php)
- [app/Modules/IdentityAndOrganizations/Actions/ManageEmployees.php](../../app/Modules/IdentityAndOrganizations/Actions/ManageEmployees.php)
- [app/Modules/IdentityAndOrganizations/Actions/ManageInvitations.php](../../app/Modules/IdentityAndOrganizations/Actions/ManageInvitations.php)
- [app/Modules/IdentityAndOrganizations/Actions/UpdateAgencySettings.php](../../app/Modules/IdentityAndOrganizations/Actions/UpdateAgencySettings.php)
- [app/Modules/IdentityAndOrganizations/Contracts/AgencyDirectory.php](../../app/Modules/IdentityAndOrganizations/Contracts/AgencyDirectory.php)
- [app/Modules/IdentityAndOrganizations/Contracts/SimulatedIdentityDelivery.php](../../app/Modules/IdentityAndOrganizations/Contracts/SimulatedIdentityDelivery.php)
- [app/Modules/IdentityAndOrganizations/DTOs/SimulatedDeliveryReceipt.php](../../app/Modules/IdentityAndOrganizations/DTOs/SimulatedDeliveryReceipt.php)
- [app/Modules/IdentityAndOrganizations/DTOs/SimulatedDeliveryRequest.php](../../app/Modules/IdentityAndOrganizations/DTOs/SimulatedDeliveryRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/AgencyAuditController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/AgencyAuditController.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/AgencyRoleController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/AgencyRoleController.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/AgencySettingsController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/AgencySettingsController.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/EmployeeController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/EmployeeController.php)
- [app/Modules/IdentityAndOrganizations/Http/Controllers/InvitationController.php](../../app/Modules/IdentityAndOrganizations/Http/Controllers/InvitationController.php)
- [app/Modules/IdentityAndOrganizations/Http/Middleware/RequireAgencyPermission.php](../../app/Modules/IdentityAndOrganizations/Http/Middleware/RequireAgencyPermission.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/AdministrationListRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/AdministrationListRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/AdministrationRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/AdministrationRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/AgencyLogoRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/AgencyLogoRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/AgencyRoleRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/AgencyRoleRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/AgencySettingsRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/AgencySettingsRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/EmployeeCreateRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/EmployeeCreateRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Requests/EmployeeUpdateRequest.php](../../app/Modules/IdentityAndOrganizations/Http/Requests/EmployeeUpdateRequest.php)
- [app/Modules/IdentityAndOrganizations/Http/Resources/AgencyRoleResource.php](../../app/Modules/IdentityAndOrganizations/Http/Resources/AgencyRoleResource.php)
- [app/Modules/IdentityAndOrganizations/Http/Resources/AgencySettingsResource.php](../../app/Modules/IdentityAndOrganizations/Http/Resources/AgencySettingsResource.php)
- [app/Modules/IdentityAndOrganizations/Http/Resources/EmployeeResource.php](../../app/Modules/IdentityAndOrganizations/Http/Resources/EmployeeResource.php)
- [app/Modules/IdentityAndOrganizations/Http/Resources/InvitationResource.php](../../app/Modules/IdentityAndOrganizations/Http/Resources/InvitationResource.php)
- [app/Modules/IdentityAndOrganizations/Models/AgencyInvitation.php](../../app/Modules/IdentityAndOrganizations/Models/AgencyInvitation.php)
- [app/Modules/IdentityAndOrganizations/Repositories/EloquentAgencyDirectory.php](../../app/Modules/IdentityAndOrganizations/Repositories/EloquentAgencyDirectory.php)
- [app/Modules/IdentityAndOrganizations/Services/AgencyAdministration.php](../../app/Modules/IdentityAndOrganizations/Services/AgencyAdministration.php)
- [app/Modules/IdentityAndOrganizations/Services/AgencyAudit.php](../../app/Modules/IdentityAndOrganizations/Services/AgencyAudit.php)
- [app/Modules/IdentityAndOrganizations/Services/AgencyLogos.php](../../app/Modules/IdentityAndOrganizations/Services/AgencyLogos.php)
- [app/Modules/IdentityAndOrganizations/Services/AgencyPreferences.php](../../app/Modules/IdentityAndOrganizations/Services/AgencyPreferences.php)
- [app/Modules/IdentityAndOrganizations/Services/ProvisionRoleTemplates.php](../../app/Modules/IdentityAndOrganizations/Services/ProvisionRoleTemplates.php)
- [app/Modules/IdentityAndOrganizations/Services/SimulateIdentityDelivery.php](../../app/Modules/IdentityAndOrganizations/Services/SimulateIdentityDelivery.php)
- [database/migrations/2026_12_03_150000_expand_agency_administration.php](../../database/migrations/2026_12_03_150000_expand_agency_administration.php)
- [docs/development/agency-administration.md](../../docs/development/agency-administration.md)
- [resources/js/components/ui/ConfirmDialog.vue](../../resources/js/components/ui/ConfirmDialog.vue)
- [resources/js/components/ui/ListPagination.vue](../../resources/js/components/ui/ListPagination.vue)
- [resources/js/components/ui/UiSelect.vue](../../resources/js/components/ui/UiSelect.vue)
- [resources/js/features/administration/administration.js](../../resources/js/features/administration/administration.js)
- [resources/js/features/administration/components/EmployeeForm.vue](../../resources/js/features/administration/components/EmployeeForm.vue)
- [resources/js/features/administration/components/RoleForm.vue](../../resources/js/features/administration/components/RoleForm.vue)
- [resources/js/features/administration/components/RolePicker.vue](../../resources/js/features/administration/components/RolePicker.vue)
- [resources/js/features/administration/components/SettingsPanel.vue](../../resources/js/features/administration/components/SettingsPanel.vue)
- [resources/js/features/administration/pages/AdministrationPage.vue](../../resources/js/features/administration/pages/AdministrationPage.vue)
- [tests/Fakes/IdentityAndOrganizations/RecordingSimulatedIdentityDelivery.php](../../tests/Fakes/IdentityAndOrganizations/RecordingSimulatedIdentityDelivery.php)
- [tests/Feature/Modules/IdentityAndOrganizations/AgencyAdministrationTest.php](../../tests/Feature/Modules/IdentityAndOrganizations/AgencyAdministrationTest.php)
- [tests/Frontend/administration.test.js](../../tests/Frontend/administration.test.js)
- [tests/Unit/Modules/IdentityAndOrganizations/SimulatedIdentityDeliveryTest.php](../../tests/Unit/Modules/IdentityAndOrganizations/SimulatedIdentityDeliveryTest.php)

Final documentation checks: the previously linked, missing phpstan.neon is now identified explicitly as absent in the quality-gate documentation; no configuration recovery occurred. Changed-file Markdown, whitespace and preservation checks are recorded in the final report.

Final lightweight verification: nine changed Markdown documents, 283 local links and 33 anchors passed; tracked/untracked text whitespace and git diff --check passed. Live route inventory has 29 unique method/path operations, with no duplicates. Source inventory is 34 modified and 48 created files; the approved ignored private flag and external private backup artifacts are accounted for separately. No files are staged and HEAD remains 642a1e0 on richa.

Milestone status: **PIXERA — MEANINGFUL BOUNDED IMPLEMENTATION COMPLETE, SPECIFIC BLOCKERS REMAIN**. Settings, logos, role/permission and agency membership management are enabled locally. Invitation acceptance/activation, new owner browser acceptance, independent Antigravity review and gated PostgreSQL concurrency/static-analysis evidence remain outstanding; complete Phase 1 acceptance is not claimed.

## Subsequent employee lifecycle source milestone — 2026-12-03

The earlier unavailable-acceptance statements above describe that milestone's historical runtime baseline. Activation, explicit invitation acceptance, recovery, verification and SMTP source are now implemented under the subsequent owner request; [the source/gate record](identity-runtime-activation.md#employee-onboarding-and-recovery-source-milestone--2026-12-03) is current. The owner chose to leave the database schema unchanged, so lifecycle activation/acceptance remain unavailable in the running application. No simulated invitation is described as delivered or verified.
