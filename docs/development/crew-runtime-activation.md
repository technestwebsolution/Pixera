# Crew runtime integration and local activation

The reviewed checkout is `richa` at `cd90d06306bec11b1f250e168c9aa9a77a494476`, served by Herd at `http://pixera.test` from the Pixera workspace. The sidebar previously defined Crew as `/employees` and replaced that target only if a Workforce permission appeared. Workforce capabilities are omitted from the catalog while its runtime is disabled. This combination made the employee-management fallback appear in the live application.

Crew now consistently targets `/crew`, Settings targets `/settings`, and employee administration retains its existing URLs under Settings → People. All seven Crew and Attendance browser shells require authentication, eligible selected agency context and enabled Identity administration. When Workforce is disabled, the shells display runtime availability, request no feature data and grant no operational access. When enabled, each page checks its specific Workforce permission. The existing API gate also rejects runtime-disabled calls. The bootstrap response includes the effective Workforce availability as presentation metadata, adding no database query.

## Read-only local evidence

A transaction with `SET TRANSACTION READ ONLY` verified the effective application connection at `127.0.0.1:5432`, database `pixera`, schema `public`. The ledger contains:

- `2026_12_04_104442_create_standalone_settings_tables`
- `2026_12_05_172948_create_workforce_tables`
- `2026_12_05_172949_add_attendance_preferences_to_agency_settings`

The three Workforce tables and `agency_settings` exist. The existing initial-administrator role has none of the ten Workforce capabilities. Its agency has one active membership. No private identity, phone, name or credential was printed. Identity runtime and administration are enabled. Workforce, Attendance and Settings configuration are disabled. Laravel configuration and route caches are absent.

## Local operational approval sequence

1. Reconfirm the exact target, ledger, table constraints and application checkout. Capture private counts and stable-ID fingerprints of users, agencies, memberships, roles, role assignments, invitations and Workforce rows. Do not recreate or seed existing records.
2. After explicit backup approval, pause writes and use the approved backup role and private authentication. Set a private `backup_dir` and `PIXERA_BACKUP_ROLE` locally. Back up private files with the database and record their checksums.

   ```sh
   umask 077
   pg_dump --host=127.0.0.1 --port=5432 --username="$PIXERA_BACKUP_ROLE" \
     --dbname=pixera --format=custom --file="$backup_dir/pixera-before-workforce.dump"
   pg_restore --list "$backup_dir/pixera-before-workforce.dump" > "$backup_dir/pixera-before-workforce.toc"
   shasum -a 256 "$backup_dir/pixera-before-workforce.dump" > "$backup_dir/pixera-before-workforce.dump.sha256"
   ```

3. Verify the backup and rehearse restoration to an approved isolated scratch target. No live migration is indicated by the verified ledger. Inspect actual constraints before activation. Do not use a broad migration batch or automatic rollback.
4. After separate explicit runtime approval enable `PIXERA_WORKFORCE_ENABLED=true`. Enable `PIXERA_ATTENDANCE_ENABLED=true` only for approved office check-in/check-out behavior. Enable `PIXERA_SETTINGS_CONFIGURATION_ENABLED=true` for Studio shift/office preferences and scoped leave-type management. Workforce reads can display missing Settings configuration truthfully. Attendance recording requires a configured office label. No shift times, office label or leave types should be fabricated.
5. After explicit role-upgrade approval, use the existing role template upgrade command for the privately verified agency UUID:

   ```sh
   php artisan identity:provision-role-templates --agency="$PIXERA_AGENCY_ID" --upgrade-initial-admin --no-interaction
   ```

   This preserves customized roles and explicitly upgrades the initial administrator. Review the resulting permission difference before proceeding. The intended Workforce additions are `crew.view`, `crew.requests.view`, `attendance.view`, `attendance.record`, `attendance.team`, `leave.view`, `leave.review`, `leave.decide`, `holidays.view`, and `holidays.manage`. The command may create missing template roles or permission catalog entries. It does not move employee memberships or role assignments. Do not execute without approval for these effects.
6. Rebuild and verify the asset manifest, refresh only caches that the runtime actually uses, and reauthenticate or reload workspace capabilities. Test Crew click, all seven direct routes, refresh, history navigation, selected tabs, Settings → People, and absence of cross-agency or stale data. Preserve existing identity and role-assignment fingerprints and review expected new role permissions.
7. If activation fails, disable the approved runtime flags first and preserve data and logs. Review a forward fix. The migrations explicitly refuse destructive rollback. Restore only after an isolated rehearsal and separate owner authorization, reconciling writes since the backup.

Bookings remains unbound, and freelancer assignment/delivery workflows remain unavailable. Overtime, payroll, location verification and Excel export gates remain closed. Preserve `PGSQL_TEST_APPROVED=no`.

## Verification boundary

The code correction is separately testable while activation is off. Actual authenticated browser acceptance requires the owner to sign in and explicitly select the agency. No local activation, permission upgrade, backup or live mutation was executed by this correction.

## Regression evidence

The isolated in-memory SQLite suite passes 503 tests with 1,980 assertions. The frontend suite passes 119 tests, including all seven enabled page compositions, all seven disabled availability compositions, canonical sidebar targets, employee-route highlighting, and bootstrap reuse during disabled Crew navigation. The disabled browser shells issue no Workforce-table reads and the disabled API rejects requests. Existing enabled tests continue to enforce permissions and agency scope. Production Vite build, PHP syntax, Pint, Composer validation and whitespace checks pass. All 139 Composer packages match the lockfile, Laravel is 13.44.1 and the advisory audit reported zero vulnerabilities. PowerShell is unavailable for the source-security/export scripts. PHPStan and the guarded PostgreSQL suite remain deferred.

Authenticated Chrome verification against the actual Herd application confirmed the Crew sidebar click opens `/crew` with the Crew heading, three Crew tabs and an Attendance action. All seven routes were opened directly at 1440×950, 1024×850 and 390×844. Crew routes have three tabs and Attendance routes have four, with no page-level horizontal overflow. Actual runtime availability screens were captured. Scheduling data and mutations remain unverified against the live environment because runtime activation and the administrator permission upgrade are pending authorization.

The authenticated follow-up also verified the Attendance button, browser back and forward, full browser refresh, the Settings sidebar destination `/settings`, Settings → People, and the compatible `/employees` page. Crew was not selected on the Employees page. These checks performed navigation and reads only.

## Owner-approved local activation — 2026-12-07

The owner explicitly approved private backup, isolated restoration rehearsal, the three runtime flags, the scoped initial-administrator upgrade and controlled test records. The local target was reconfirmed as `127.0.0.1:5432/pixera/public`.

A private custom-format dump, media archive, configuration copy, checksums and baseline fingerprints were saved under ignored `storage/app/private/runtime-backups` with restricted permissions. A uniquely named scratch database was created and restored. All twelve captured table fingerprints matched the restore. The dump checksum was reverified after activation. Backup details and private identifiers remain in the private directory.

Enabled `PIXERA_SETTINGS_CONFIGURATION_ENABLED`, `PIXERA_WORKFORCE_ENABLED` and `PIXERA_ATTENDANCE_ENABLED`. The existing initial-administrator role received exactly the ten reviewed Workforce permissions through `ProvisionRoleTemplates`. Its other role assignments and the other existing roles were preserved. Role-permission rows increased from 17 to 27, and identity audit events increased from 6 to 7 for the authorized upgrade. Ten other baseline tables matched their complete row fingerprints after activation. All private configuration outside the three approved flags matched its backed-up content. No migration was executed. Configuration and route caches were absent, so no cached runtime state needed replacement.

Controlled PostgreSQL persistence checks ran on the restored scratch database inside a rolled-back transaction. They covered brand, shift and office preferences, personal notifications, watermark, leave types, teams, crew roles, idempotent check-in/check-out, duplicate rejection, monthly retrieval, leave submission and approval, overlap rejection, calendar leave visibility, holiday creation/edit/archive, and private logo and cover operations. A synthetic employee was used only in that scratch transaction. No false attendance was created for the real employee and no owner preferences were overwritten.

The actual authenticated Herd browser loaded all seven activated pages at desktop, tablet and mobile viewport sizes without page overflow. Big dates displayed the existing agency member and a fourteen-day window. Freelancer requests retained its unavailable integration state. Authenticated API reads for Studio, notifications, watermark, the three scoped list categories, audit, schedule, Today and Month all returned HTTP 200. The workspace exposed exactly ten Workforce capabilities. All eleven Settings items and the vertical Settings layout remained visible.

The live office label, working hours and leave types were initially empty. The owner was asked for actual configuration values. Check-in remains configuration-dependent until an office label is saved, and leave submission requires an active scoped leave type. Live data-entry and reviewer interactions are distinct from the scratch persistence checks above and are not claimed as fully verified by this read-only browser pass.

Post-activation verification passed 503 isolated Pest tests / 1,980 assertions, 119 frontend tests, production build, Pint, Composer validation and whitespace checks. The Composer security audit reported zero advisories. PHPStan remains deferred and PowerShell source/export checks are unavailable. The guarded PostgreSQL test suite was not run and its approval setting was preserved.

Recovery starts by disabling the three activated flags and retaining the upgraded audit history for review. The pre-activation configuration copy and verified dump are available privately. Rehearse any proposed restore on an isolated database and obtain separate approval before live restoration or removal of historical data.

### Owner configuration supplied after activation

The owner deferred the office label and supplied “9 to 7”, “Sick leave” and “paid leave”. The shift was interpreted as 09:00–19:00 in the existing agency timezone. These hours and the active scoped types “Sick leave” and “Paid leave” were saved through the authenticated Vue forms. Reloading Settings with the leave-type category reselected verified both types, and the live Attendance and Leave pages displayed the saved configuration and usable leave-type controls.

The final read-only check confirmed all three flags true, 27 role-permission rows, 10 audit events, and no live attendance, leave or holiday records. Nine baseline tables still matched their original full-row fingerprints; the Settings row and two list items are the explicitly supplied owner additions. No private configuration changed beyond the three approved runtime flags. Workforce has eight indexes and eleven recorded table constraints. The private backup checksum still matches.

The office label remains intentionally unset. Real check-in is therefore pending owner setup. No real-person attendance or synthetic leave was added to the development agency. All recorded check-in/check-out and reviewer lifecycle mutation evidence comes from the isolated PostgreSQL scratch transaction, rather than the live Vue user flow. Future owner setup should preserve the existing validation warning for the legacy email-like contact phone until the owner supplies its correction.

The initial operator identity, agency, employee memberships, roles and role assignments were preserved. Backups, media, scratch scripts and private identifiers were excluded from Git. The scratch database remains available locally for reviewed follow-up verification.
