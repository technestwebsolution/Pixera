# Crew, Scheduling and Attendance

Implementation preflight for `richa` at `728e2b7ffe99652bfff065ade27a78c45563101a`. The brief was received as text. The owner subsequently approved the written layouts for implementation.

## Existing contracts and dependencies

- Identity and Organizations owns identities, eligible agency memberships, customizable authorization roles, employee invitations and agency audit. Workforce should consume scoped interfaces from that module and keep operational crew roles distinct from authorization permissions.
- The existing Agency Settings screen is mounted at `/settings/agency`. Settings teams, crew roles and leave types have a gated master-list API. The proposed Settings pages have no browser registration in this baseline. Working hours and office location have no implemented Settings configuration contract.
- At preflight the checkout had no Workforce or authoritative Bookings persistence. Keep shoot allocation and shoot-venue attendance gated. Independent attendance, leave and holiday behavior can proceed where its own policies and required dependencies are available.
- The active lockfile contains no approved native spreadsheet writer. Keep Excel export gated until an approved implementation is available.

## Proposed Bookings interface for Workforce

Bookings owns the schedule, shoot identity and staffing requirements. Workforce needs an agency-scoped read over a bounded date window, plus a transaction-safe way to revalidate a shoot and slot before assignment. Reuse the same contract for daily and fourteen-day views.

| Fact | Required contract |
| --- | --- |
| Scope and identity | Server-verified agency context, stable shoot and slot references, and authorized project reference and display labels. |
| Timing | Authoritative shoot start and end instants when known, enough date information to place the shoot in the agency-local calendar, and explicit missing timing. |
| Venue | Authorized venue reference and display label when available. |
| Staffing | Operational role reference and required position count per slot. Workforce derives filled and open counts from its own authorized allocations. |
| Mutation preconditions | Current shoot and slot availability and a revision or locking contract that lets Workforce revalidate availability while allocating. Cancellation and conflicting-time handling depend on the approved booking and assignment policies. |

Represent integration unavailable, no scheduled shoots, and scheduled shoots with no open positions as separate outcomes. Keep the interface proposal free of new booking tables and production fixtures. The deferred booking and assignment decisions remain governed by [Q-06 in the controlled addendum](../requirements/urs-addendum-v1.0.md#deferred-decisions-and-implementation-fences).

## Source implementation

The owner approved the written layouts as a fallback for missing mockups. The application uses its existing authenticated workspace shell and sidebar. The Crew link opens the permitted Crew or Attendance route when Workforce capabilities are present, and retains the existing employee destination otherwise.

| Browser route | Vue page | First request under `/api/v1/workforce` |
| --- | --- | --- |
| `/crew` | `SchedulePage.vue` | `GET crew/schedule` |
| `/crew/one-day` | `SchedulePage.vue` | `GET crew/day` |
| `/crew/freelancer-requests` | `FreelancerRequestsPage.vue` | `GET crew/requests` |
| `/crew/attendance` | `AttendanceTodayPage.vue` | `GET attendance/today` |
| `/crew/attendance/month` | `AttendanceMonthPage.vue` | `GET attendance/month` |
| `/crew/attendance/leave` | `LeavePage.vue` | `GET leave` |
| `/crew/attendance/holidays` | `HolidaysPage.vue` | `GET holidays` |

- Every Workforce request requires Sanctum, explicit eligible membership, a matching `X-Pixera-Agency` header and a current role capability. The permission catalog exposes Workforce capabilities only when enabled. Existing administrator continuity checks retain their original capability set. Review any role upgrade and delegate specific capabilities through the existing role system before activation.
- Attendances use server-generated UTC timestamps, an agency-local check-in date, and snapshots of the timezone, configured shift, and unverified office label. Check-out names the caller's open session. Retries reuse its identifier. Database constraints prevent simultaneous open sessions and multiple records on the same local date. Open sessions can be closed across midnight without splitting intervals or inferring overtime. Month projects completed duration only and pages the recorded people in groups of 50. Date detail uses records already loaded for those people.
- Leave uses Settings leave-type IDs with a retained name snapshot. A request starts pending. The requester can cancel a pending request; a reviewer with both review and decision permissions can approve or reject a different member's pending request. Reviews and holiday edits require the current revision. Approved leave appears in the schedule and attendance summaries without reasons. There is no approved-leave cancellation or owner self-approval exception.
- Holidays are agency-local dates with one active holiday per date, revision-controlled editing and archival. Holiday entries do not change assignments or historical attendance.
- Agency Settings adds same-day shift times and an office label to the existing revisioned Studio settings record. Setting a label does not verify a location. The main Settings catalog and the existing employee, role and invitation pages retain their current routing.
- The Bookings read interface is unbound in production. The schedule distinguishes an unavailable integration from an authoritative empty window and from a fully staffed window. Big dates shows current active studio memberships, without treating membership as evidence of crew eligibility. Assignment writes and freelancer acceptance are gated pending authoritative shoot, slot, eligibility, rate and reservation contracts.

## Activation gates and acceptance

Both `PIXERA_WORKFORCE_ENABLED` and `PIXERA_ATTENDANCE_ENABLED` default to false. Owner approval is required for database operations and runtime activation. Review the existing Identity and Settings migrations first, then the two incremental Workforce migrations. The attendance preference migration adds nullable fields to the existing Settings table. Workforce tables use agency-scoped foreign keys and retain historical records. Both migrations explicitly refuse unattended rollback. Keep the PostgreSQL test approval disabled until its separate safety process authorizes a guarded test run.

For manual acceptance in an approved test environment, verify each direct URL, refresh, history navigation, permissions, and the selected tab's network requests. Test the office preference form, check-in and check-out dialog, monthly detail, leave request and review dialogs, and holiday form and archive confirmation. Compare desktop, tablet, and mobile layouts once browser verification is available.

Activation also depends on decisions about attendance eligibility, workdays, lateness, breaks, overtime, overnight shifts, corrections and multiple sessions, leave review hierarchy and balances, holiday attendance expectations, GPS and evidence privacy, freelancer delivery and rates, and payroll. Native Excel export remains disabled pending an approved XLSX implementation. Source work did not enable external notification, Google Drive, biometric, payroll, financial, or location-verification behavior.

## Verification evidence

On the isolated in-memory SQLite fixture, Pest passed 500 tests with 1,906 assertions (including 10 Workforce tests). The frontend suite passed 113 tests, including actual Vue server rendering of the seven route compositions and one scoped data request per selected page. Production Vite build, PHP syntax, Pint, Composer validation and Git whitespace checks passed. PHPStan, PostgreSQL concurrency and browser visual verification remain pending. Herd reported no registered site, and PowerShell was unavailable for the repository source/export scripts.

| Fixture endpoint | SQL queries including middleware | JSON bytes |
| --- | ---: | ---: |
| Big dates | 8 | 952 |
| One day | 5 | 109 |
| Freelancer requests | 4 | 58 |
| Attendance Today | 12 | 223 |
| Attendance Month | 12 | 188 |
| Leave | 8 | 1,220 |
| Holidays | 5 | 587 |

Measurements used a single synthetic agency and member with empty activity. They are functional baselines, not load-test results. Vite built the layout as a 2.68 kB chunk and the six page chunks at 0.79–4.89 kB each, before compression. Browser request counts including session restoration and authenticated visual behavior remain unmeasured.

The existing PHP vendor tree differs from the lockfile. Composer's dry run reported one install, 27 replacements and one removal. The read-only audits of both sets reported zero security advisories. Automatic approval review rejected package restoration pending explicit owner permission. The lockfile was preserved.

## Database ownership update — 2026-12-08

The owner selected [ADR-006 database-per-tenant architecture](database-per-tenant-architecture.md). Historical results above retain their original scope. Identity, memberships, roles and platform authority stay central; implemented agency business persistence now resolves the selected dedicated tenant explicitly. Follow the [ownership inventory](tenant-table-ownership.md), [migration](tenant-database-migrations.md) and [security testing](tenant-security-testing.md) requirements. No future business module may return to shared persistence; activation and authenticated acceptance remain separate evidence milestones.


## Tasks continuation — owner design and workflow approval 2026-12-10

The owner visually accepted Cash Book/Payments and authorized Tasks using the existing Pixera design: searchable list and creation drawer, optional Event, assigned studio member, priority/deadline, To do → In progress → Submitted for review → Approved, with revision requests returning work to In progress. Administrators manage/review all tasks; members work on their own assignments. Private completed photographs are JPG/PNG up to 10 MB each. This approval resolves the bounded Tasks lifecycle only; it does not approve gallery selection/reopening rules or other deferred Q-09 decisions.

Source mounts `/tasks` and `/tasks/{uuid}` and protected `/api/v1/tasks` APIs. Dedicated tenant migration `0004_tasks.php` adds task, history and private document records; old migration payloads remain unchanged. Central authentication/membership remain authoritative, task history/documents are insert/read only, task updates require revision checks, and repeated create requests bind their payload. Every review round requires a new completed photograph before submission. Other members cannot read or mutate unassigned tasks unless currently authorized to manage/review them.

Source verification includes the full backend/frontend suites, real competing task transitions, schema-four tenant isolation and private-photo backup/restore rehearsal. A missing private-media prefix for Cash Book receipts was also corrected and covered by populated receipt backup/restore tests. The owner subsequently approved scoped local Tasks activation. Fresh central/media/configuration/vault backups and all three tenant backups were restored and verified before migration. Only additive migration 0004 was applied; all three tenant mappings are ready on schema 4/generation 1. Four Tasks permissions were granted only to the existing eligible initial-administrator roles. Only PIXERA_TASKS_ENABLED and PIXERA_TENANT_SCHEMA_VERSION changed; prior records, permissions and APP_KEY were preserved. The existing provisioning worker was restarted to load schema 4. Actual owner-authenticated sidebar/direct/refresh, real member/Event lookups and desktop/tablet/mobile screens were checked, with no mobile overflow. In the existing isolated synthetic agency, the full create/start/upload/submit/revision/upload/submit/approve workflow persisted with eight history entries and two verified private photographs. No owner task records were created. Owner visual acceptance remains pending before the next module. Final automated evidence: 808 Pest tests / 4486 assertions, 212 frontend tests and 26 disposable PostgreSQL tests / 188 assertions. Private activation/recovery evidence is under Library/Application Support/Pixera/Backups/tasks-20261210-162307-c1b23791. Earlier module records retain their historical activation status. Existing modules' filter dropdowns were removed under the owner's explicit instruction, retaining search, essential dates and archive restoration access.
