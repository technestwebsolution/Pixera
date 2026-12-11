# Pixera Vue frontend standards

Status: **The global monochrome design standard below is OWNER APPROVED and mandatory. Other Phase 0.5 conventions retain their existing provisional status.** [ADR-003](../architecture/decisions/ADR-003-laravel-vue-api-first.md) fixes same-repository Vue and versioned APIs. Vue 3 and the compatible Vite Vue plugin are installed under the separately authorized frontend implementation; this guide authorizes no additional dependencies.

## Pixera global design standard

**PIXERA GLOBAL DESIGN STANDARD — OWNER APPROVED**

Pixera uses a premium black, white and neutral-grey monochromatic design system. All existing and future frontend modules must follow centralized design tokens and reusable UI components. Decorative colored accents are prohibited unless explicitly approved by the owners. Semantic feedback colors may be used sparingly where necessary for accessibility.

This approved decision supersedes the provisional indigo/violet theme. It applies to authentication, agency selection, dashboard, CRM, bookings, calendar, clients, team management, finance, galleries, album selections, face recognition, reports, settings, platform administration, future client-facing interfaces and mobile layouts. It does not authorize implementation of these future capabilities.

### Single source of theme values

[resources/css/app.css](../../resources/css/app.css) owns CSS custom properties; its inline Tailwind theme exposes brand, surface, canvas, ink, muted, line and danger utilities. Components inherit these tokens rather than embedding color literals or decorative color utilities. Use semantic names such as `text-brand`, not color-specific class names. No dark-mode toggle or additional UI library is introduced.

| Purpose | Shared token | Approved initial value |
| --- | --- | --- |
| Primary / hover / foreground | `--primary` / `--primary-dark` / `--primary-foreground` | #000000 / #262626 / #FFFFFF |
| Canvas / surface / dark surface | `--background` / `--surface` / `--dark-surface` | #FAFAFA / #FFFFFF / #171717 |
| Main / secondary / muted text | `--ink` / `--secondary` / `--muted` | #171717 / #525252 / #737373 |
| Border / strong border | `--border` / `--border-strong` | #E5E5E5 / #D4D4D4 |
| Disabled background / foreground | `--disabled-background` / `--disabled-foreground` | #F5F5F5 / #737373 |
| Focus on light / dark surfaces | `--focus` / `--focus-on-dark` | #171717 / #FFFFFF |

The same file owns neutral illustration shades, on-dark text, selected navigation, overlays, shadows, semantic feedback, font family/weights/sizes, spacing, control heights and radii. Extend this central vocabulary only when needed; reuse the existing button, input, password, error, spinner, card, empty-state, navigation and branding components. The login brand panel and dashboard sidebar use dark surfaces; form/workspace/cards use light surfaces. Agency selection uses explicit black borders plus its checked indicator. Disabled modules remain disabled and labeled Planned.

### Accessibility and behavior

Maintain visible keyboard focus on both light and dark surfaces, associated labels, input error descriptions, text feedback alongside semantic colors, explicit selection, loading announcements and reduced-motion behavior. Normal small text must have adequate contrast against its actual surface; avoid light-grey body text. Preserve mobile navigation behavior and responsive single-column forms. Semantic red/green/amber tokens are reserved for genuine error/success/warning feedback, never decoration or branding.

Theme edits must preserve password handling, validation, authentication boundaries and the development-only synthetic preview gate. Run `npm run build`, `node --test tests/Frontend/validateSignIn.test.js`, the isolated Pest suite, Pint check-only and `git diff --check`. Review login and agency/dashboard previews at desktop/mobile sizes when browser tooling is available; record unavailable visual, keyboard and console checks honestly. Generated production assets must be rebuilt, never hand-edited.

## Proposed feature organization

~~~text
resources/js/
  app.js
  api/                    # transport, approved session/CSRF, safe error mapping
  components/             # reused accessible UI primitives
  composables/            # genuinely shared reactive behavior
  layouts/
  features/
    example/
      pages/
      components/
      composables/
      api/
  locales/                # only when approved language resources are introduced
~~~

Use PascalCase component/page names such as RecordListPage.vue, meaningful event/prop names and use-prefixed composables such as useRecordList. Example feature is hypothetical, not a new business module. Pages coordinate feature behavior; layouts own shared navigation/structure; components own bounded presentation/interactions. Extract shared components/composables only when reused or a clear test boundary exists.

Vue 3 Composition API, JavaScript Single File Components and the compatible Vite Vue plugin are in use. Router, store library, UI toolkit, i18n package and a broader component/browser test runner remain Open Questions. Default to the least new tooling justified by a reviewed task; no dependency is implicitly selected by a folder or example.

## API client, state and authorization

All business operations consume the documented /api/v1 APIs; no direct DB/provider credential access or alternate frontend business workflow. Central transport handles approved base URL, credentials, CSRF, safe request correlation, cancellation and response/error normalization. Feature API files express resource intent, not another universal model CRUD layer. Backend validation/calculation/authorization remains authoritative.

Keep server state, form drafts, session identity, member agency selection and client G/R authorization context distinct. Local component state is enough for local behavior; a shared store needs demonstrated cross-page use and approved tooling. Store no access/link/CSRF/provider secrets in localStorage or URLs/logs. Exact session/bootstrap/link transport follows Q-05, never an improvised token flow.

Member agency switching cancels/invalidates in-flight requests and scope-specific cached data. Compare the response's captured agency/context/generation with the current view before applying it; cancellation alone does not stop every stale completion. Cache keys include agency plus authorization/subject/permission version where needed. Clear sensitive views on logout/revoke/expiry; do not briefly show another agency's cached content.

A registered global client discovers only explicit own resource grants; no membership/CRM lookup follows from login. Guests retain separate constrained sessions. Do not combine guest and authenticated cookies into broader rights or reset subject selection allowance on login/reissued links. Secure guest-to-account proof/linking and ADR-004/authorized-link clarification remain implementation blockers, not UI choices.

## Forms, states and error handling

Use controlled component interfaces and clear labels/help. Client validation improves feedback only; render server field errors without replacing authoritative rules. Never recalculate authoritative quotation/balance/selection limits in a way that changes accepted server results. Respect versions/idempotency on commands; disabling a button alone does not prevent duplicates.

Represent loading, empty, partial, error, forbidden, expired/revoked, pending-processing and stale/conflict states deliberately. Preserve safe form drafts on validation/network failure without logging private data. Avoid double submission, accidental retries of uncertain payment/message commands and optimistic updates for financial/irreversible operations unless explicitly designed.

Handle 401 by the correct sign-in/access-recovery flow; distinguish permission denial, absent resources, 409 stale version, 422 fields and 429 Retry-After. Do not turn provider/no-match failures into Full Gallery access. Face matches are not identity proof.

## Responsive, accessible and localized presentation

Use semantic headings/forms/buttons, associated labels, keyboard access, visible focus, appropriate contrast, screen-reader error/loading announcements and meaningful alternative text without exposing private information. Manage focus after navigation/dialog/error. Test layout at agreed mobile/desktop sizes, zoom and long translated text. Accessibility criteria and exact browser matrix need Q-19 approval; these practices do not claim an approved numeric compliance level.

URS-077–081 require English/Gujarati/Hindi message templates. Keep message locale, client preference and rendered template version explicit. Q-15 fallback precedence is DEFERRED — NOT APPROVED. Do not hardcode the proposed preference/default/English chain or silently expand into full UI translation. Prepare translatable presentation boundaries, Unicode-safe input and locale-aware display once approved; server stores canonical currency/instant values. No frontend float arithmetic for money.

Reusable primitives should support validation, disabled/loading states and keyboard/screen-reader semantics consistently; avoid exporting business permissions from UI components as authority. Branding renders validated server-approved fields; Q-17 capabilities remain deferred.

## Frontend tests and readiness

Until a runner is approved/installed, document planned component/composable, transport, cancellation/stale-context, form-error, keyboard and responsive journeys; record manual evidence only when executed. Backend API tests cannot certify a working Vue UI. Later tests must cover member switching, separate G/R contexts, unauthorized/expired gallery content, double-submit/version conflicts, translated messages and sensitive-data cleanup.

This guideline introduces no additional test runner, browser download or UI package. Link the chosen runner/browser/version/accessibility evidence into [Ready/Done](definition-of-done.md) after approval.

## Owner-approved delivery and performance standards

Recorded 2026-12-04 for all current and future Pixera user-facing work. These explicit owner rules supplement existing architecture/security requirements; they do not authorize future modules or dependencies.

1. Develop backend and frontend together for user-facing functionality. Connect completed UI to actual approved APIs and test both sides; never use dummy responses to imply delivered functionality.
2. Obtain owner-provided design screenshots or explicit design approval before new page design or redesign. Preserve approved existing designs. For the current dashboard, the detailed written design is the implementation reference following the owner's instruction to proceed; screenshot fidelity remains unverified because images were not received.
3. Reuse centralized Vue components and the single theme in resources/css/app.css. Avoid competing UI primitives, libraries or styling systems.
4. Maintain the approved black, white and neutral-grey theme. Semantic feedback colors remain narrowly allowed; decorative gradients/unrelated colors are not part of the dashboard design.
5. Follow SOLID, DRY, KISS and separation of concerns. Use focused responsibilities, descriptive names and early returns. Functions around 10–30 lines are a review preference; review those exceeding 50 lines without fragmenting simple code to meet a count.
6. Keep controllers thin and pages focused on composition. Extract meaningful workflows into owned Actions/Services and complex reactive behavior into composables. Do not add pass-through abstraction layers.
7. Prevent N+1 queries, query-in-loop patterns, loading whole datasets for counts and redundant API calls. Eager-load only needed relationships/columns, aggregate in the database and paginate large collections. Preserve fresh authorization at security boundaries.
8. Measure query counts, request counts, payload/bundle sizes and relevant execution time before claiming performance improvements. Avoid unnecessary deep watchers/animation; ignore or cancel stale requests and lazy-load protected pages where appropriate.
9. Display only actual business facts. Unknown counts/amounts are an em dash with an explicit unavailable state, not zero. Financial definitions/date boundaries/currency need approval and implementation with the owning backend module before real summary aggregation.
10. Preserve existing approved login, registration and agency-selection appearance and behavior. Shared changes require regression checks; new styles must be scoped away from those screens.
11. Test backend and frontend together, including permissions, tenant switching, revoked context, stale requests, failure/loading states and safe disabled features. Report unavailable browser/visual checks honestly.

### Dashboard and sidebar contract

The studio sidebar groups and labels are owner-approved: STUDIO (Dashboard, Tasks); SALES (Leads, Quotations, Clients, Payments); WORKSPACE (Events, Crew, Cash Book, Galleries); AI (AI Photo Selection, Album Studio, Same Day Posts); TEAM (Invitations, Roles & Permissions, Settings). Future entries remain visible, disabled and labelled Coming Soon. Implemented entries use actual registered routes and current backend capabilities.

Selected agency name, role, timezone and logo reference come from the trusted workspace response. Private logos retain existing authorization; members without logo permission receive initials. Context-bound URLs and stale-response cleanup prevent an old request from displaying a different selected agency. Appearance preferences may store collapse/group/checklist visibility only; never store credentials, permissions or tenant authority.

Getting Started uses exactly the four approved steps. Only persisted studio creation currently contributes completion. Bookings, media and galleries remain unavailable. Studio Summary uses the four approved labels and one Weekly/Monthly/Yearly control, initially Monthly; no statistics requests/calculations are fabricated while the owning modules are absent. Today's Shoots describes unavailable scheduling rather than claiming an empty day.

Use tenant/authorization-scoped cache keys only when caching is justified; invalidate affected data and never cache stale permission grants. No Redis/infrastructure addition is approved by these rules. Keep external network work out of dashboard requests; use appropriate queues when those future capabilities are approved.

### Current dashboard verification scope

The dashboard redesign adds source and tests only, with no migration, development/PostgreSQL connection, private environment change, dependency install, privilege grant or platform/lifecycle activation. The five previously reviewed Phase 1 security findings remain unresolved and are not represented as corrected by this UI work. Existing registration amendments and all other developer work are preserved.

### Dashboard redesign verification — 2026-12-04

Implementation baseline: branch `richa`, commit `972d851`; working tree was clean at task entry. The owner's subsequent instruction to proceed followed the branch change. The detailed written design is used; the referenced screenshots and the remainder of the request after the truncated testing section were not received.

**Delivered behavior.** The floating/collapsible sidebar, expandable groups, mobile drawer, fixed user actions, contextual branding, timezone-aware greeting, four-step checklist, common period control, four honest unavailable statistics, Today's Shoots and permission-aware Quick Actions use shared Vue components. Agency identity/roles/timezone and persisted studio completion come from existing trusted APIs. No new business endpoint or table was introduced. A private logo still requires the existing settings-view capability; otherwise initials are shown. Versioned logo URLs include the agency identifier; both the server and client reject stale/foreign scope. The client aborts old logo requests, ignores stale responses and revokes object URLs.

**Performance evidence.** Capability presentation now reads the complete supported set in one scoped query instead of one query per each of the 14 catalog entries. Existing authorization checks remain fresh and separate. The API regression budget is at most two permission queries per dashboard request, including a five-role fixture. A complete `/me` workspace response is reused instead of fetching the dashboard again. Dashboard and agency-administration pages are lazy-loaded. Final production output: entry JavaScript 51.86 kB (18.36 kB gzip), shared Vue runtime 62.01 kB (24.35 kB gzip), dashboard page 11.69 kB, dashboard layout 12.02 kB, application CSS 50.82 kB (10.97 kB gzip). These are build/query measurements, not a live latency or Lighthouse certification.

| Executed check | Actual result |
| --- | --- |
| `php vendor/bin/pest --configuration=phpunit.xml --compact` under forced isolated SQLite/test environment | PASS, exit 0: 447 tests, 1,474 assertions; baseline 441/1,434 plus six new dashboard tests/40 assertions |
| `node --test tests/Frontend/*.test.js` | PASS, exit 0: 90 tests; baseline 71 plus 19 new helper/component tests |
| `npm run build` | PASS, exit 0: Vite 8.3.8, 64 transformed modules; real Vue components compiled and production chunks generated |
| `php vendor/bin/pint --test` | PASS, exit 0, after formatting only task-owned PHP files |
| `composer validate --strict` | PASS, exit 0 |
| `composer check-platform-reqs` | PASS, exit 0, PHP 8.5.13 |
| `composer audit --locked --no-interaction` | FAIL, exit 1: one newly reported High Laravel advisory, PKSA-7567-ypy7-f3yn / CVE-2026-142610 |
| Internal links/anchors in four changed instruction/standards documents | PASS: 54 links, nine anchor references, no failures |
| `git diff --check` and non-ignored untracked source whitespace | PASS |
| PHPStan | DEFERRED: original configuration remains absent; no recovery, suppression or bypass attempted |
| Browser/desktop/mobile visual, pointer/keyboard and console verification | NOT VERIFIED: two available browser-helper attempts failed before opening a page with OS error 267; no screenshots claimed |

The new [Laravel advisory](https://github.com/advisories/GHSA-c25c-x5r7-2v5m) affects installed Laravel 13.43.0; Composer reports a fix at 13.44.1. Dependency remediation is separate from this UI task; neither Composer file nor installed packages were changed. The five previously reported Phase 1 findings are not closed here: role-reactivation escalation, last-admin eligibility, email canonicalization, platform membership-read audit coverage and source-scanner false positives. Existing protections are preserved without claiming those outstanding defects were repaired.

New tests exercise actual API responses, permission denial, revoked/foreign contexts, settings refresh, stale logo scope, permission query growth, preferences, exact labels, timezone boundaries, stale logo cleanup and rendered Vue components. Server-rendered component assertions verify markup/states and compilation; they do not substitute for browser interaction, responsive layout measurement or full runtime acceptance.

**Preservation.** Baseline hashes confirm unchanged login/registration/agency-selection source, original dependency manifests/locks, private environments, existing migrations, database guards and unrelated source. The generated Laravel Boost block remains byte-identical. PostgreSQL test approval remains unchanged; no PostgreSQL/development connection, migration, runtime activation, archive regeneration, staging, commit, push or merge occurred.

**Manual acceptance still required.** With the existing approved local runtime and normal Vite setup, sign in through `/login`, explicitly select an agency, then open `/dashboard`. Check expanded/collapsed navigation and groups, mobile drawer/focus return, period controls and checklist hide/reopen. Confirm branding after an authorized settings update and an explicit agency switch; a user without logo permission must see initials. Confirm Crew/Invitations/Roles/Settings obey current permissions and unfinished items remain disabled. No credentials or test accounts should be created merely for this redesign.

### Dashboard task file inventory

Eighteen existing files modified and twenty files created; generated production assets remain ignored. Repository-relative paths:

~~~text
.ai/guidelines/storix.md
AGENTS.md
app/Modules/IdentityAndOrganizations/Contracts/AgencyWorkspace.php
app/Modules/IdentityAndOrganizations/Http/Controllers/AgencySettingsController.php
app/Modules/IdentityAndOrganizations/Http/Controllers/DashboardController.php
app/Modules/IdentityAndOrganizations/Http/Controllers/IdentityController.php
app/Modules/IdentityAndOrganizations/Http/Resources/AgencySettingsResource.php
app/Modules/IdentityAndOrganizations/Repositories/EloquentAgencyWorkspace.php
app/Modules/IdentityAndOrganizations/Services/AgencyLogos.php
docs/development/ai-agent-workflow.md
docs/development/frontend-standards.md
resources/css/app.css
resources/js/App.vue
resources/js/app.js
resources/js/components/ui/AppIcon.vue
resources/js/composables/useIdentitySession.js
resources/js/features/dashboard/pages/DashboardPage.vue
resources/js/layouts/DashboardLayout.vue
resources/js/components/dashboard/DashboardGreeting.vue
resources/js/components/dashboard/GettingStartedCard.vue
resources/js/components/dashboard/OnboardingStep.vue
resources/js/components/dashboard/PeriodFilter.vue
resources/js/components/dashboard/QuickActionItem.vue
resources/js/components/dashboard/QuickActions.vue
resources/js/components/dashboard/StatisticCard.vue
resources/js/components/dashboard/StudioSummary.vue
resources/js/components/dashboard/TodayShoots.vue
resources/js/components/layout/AppSidebar.vue
resources/js/components/layout/SidebarBrand.vue
resources/js/components/layout/SidebarGroup.vue
resources/js/components/layout/SidebarUserMenu.vue
resources/js/components/layout/studioNavigation.js
resources/js/composables/useAgencyLogo.js
resources/js/composables/useSidebarPreferences.js
resources/js/features/dashboard/dashboardPresentation.js
tests/Feature/Modules/IdentityAndOrganizations/DashboardPresentationTest.php
tests/Frontend/dashboard.test.js
tests/Frontend/dashboardComponents.test.js
~~~

### Authentication verification follow-up (2026-12-04)

The [subsequent focused checkpoint](identity-runtime-activation.md#authentication-verification-checkpoint-2026-12-04) corrects the five source-security categories reported above and records fresh application/scanner evidence. The earlier dashboard verification remains historical. No dashboard, login, registration, agency-selector or token/theme source was redesigned in this follow-up; the committed design remains intact. Fresh frontend tests and production compilation pass. Browser startup still fails with error 267, and reference-image paths remain unavailable, so screenshot fidelity and live responsive/keyboard acceptance are not claimed. The current Laravel advisory, PostgreSQL/SMTP/CI gates and independent patch review remain outstanding.

### Settings implementation conventions

See [Settings architecture and API inventory](settings-module.md). Reuse shared components and monochrome tokens; do not duplicate employee, invitation, role or logo workflows. Load only the active authorized tab, capture its agency scope, deduplicate submissions and ignore stale responses. Project explicitly editable fields into drafts and preserve recoverable edits. Navigation visibility never grants server authority. Never display fabricated commercial or integration state. Settings visual implementation is currently deferred by the owner until screenshots are supplied; the headless helpers are not visual acceptance.

## Permanent Vue UI system

The owner-approved global Pixera system applies to every mounted and future user-facing page. Use `resources/css/app.css` as the sole palette, typography, spacing, responsive-theme, sizing and interaction-token source. Use `resources/js/components/ui` for recurring UI: buttons, fields, cards, tables, badges, people, page links, feedback, dialogs and drawers. Do not create competing component libraries, per-module button/field styles or local color/font token sets. Feature-specific layouts remain valid where they represent real workflows (for example a calendar or quotation preview), while shared primitives still own common controls.

Every route must remain usable on desktop, tablet and mobile, preserve browser zoom, keyboard focus, labels and feedback semantics, and constrain wide data/calendar scrolling to its own region. Functional modules ship their authorized backend/API and mounted frontend together. Use approved design references before designing new business pages; preserve accepted layouts. Verify actual application pages in a real browser, inspect responsive layouts/navigation/forms/states and record screenshots when browser access exists. Never claim browser verification from SSR, fixture data or compilation alone. Keep existing pages route-accessible and include route-to-page/component plus responsive status in [the UI design-system coverage guide](ui-design-system.md). Keep pages and functions focused, avoid duplicate requests/dependencies/styles, and report coverage exceptions and evidence.

Shared changes must not remove tenant scope, permission checks, server validation, focus management, disabled-runtime states or existing workflows. Component tests complement full frontend/backend tests and real browser evidence. Complete each module through one coherent implementation and verification workflow before moving to another module.

## Vue component architecture and acceptance

Use Vue single-file components and the Composition API. Shared UI belongs in `resources/js/components/ui`, workspace navigation and shell components belong in `resources/js/components/layout` or `resources/js/layouts`, and domain composition belongs in `resources/js/features/<feature>`. Keep generic request state in `resources/js/composables`. Presentational primitives take explicit props, emit documented events, use slots for content and use `v-model` for editable fields. Keep data fetching, agency scope and mutations in the consuming features. Use native semantic controls directly when a reusable wrapper adds no behavior.

| Need | Canonical implementation |
| --- | --- |
| Buttons, fields, choices and forms | `UiButton`, `TextInput` for text, search, telephone, email, numbers and native date/time controls, `UiTextarea`, `UiSelect`, `FormError`, and `UiImageUpload` for local image selection. Use native checkboxes and radios and the feature's shared selection control for compound choices. |
| Content, tables and status | `UiCard`, `UiDataTable` with caller-owned scoped headers and row actions, `UiStatusBadge`, `UiPerson`, `ListPagination`, and the existing dashboard `StatisticCard` for dashboard metrics. |
| Navigation, overlays and feedback | `UiPageLink` for internal sections, `DashboardLayout` for the workspace heading and content, the existing global sidebar drawer and account menu, `ConfirmDialog`, `UiRequestState`, `LoadingIndicator`, and `EmptyState`. Compose secondary navigation and filter controls around these primitives. |

Use `resources/css/app.css` for palette, type, spacing, borders, radii, shadows, dimensions, responsive rules and interaction states. White, black and neutral grey remain the application theme. Reserve semantic status colors for supported states. Studio client-brand preferences are separate data and must never change the application palette. Preserve visible focus, labels, keyboard controls, disabled states, and scroll regions for wide tables. Preserve the approved sidebar, authentication and Settings layouts.

Obtain owner screenshots or an approved written layout before design and create an original Pixera interface. For functional work, connect the Laravel endpoint and mounted Vue route with current server-side authorization, tenant scope, validation and loading, error and empty states. Verify the actual mounted pages across desktop, tablet and mobile and measure relevant request, query and bundle behavior. API tests complement browser verification. Owner visual acceptance is required before proceeding to the next module.

### Crew and Settings component audit

The mounted pages already used shared buttons, text fields, selects, cards, pagination, confirmation dialogs, and loading indicators. The audit found repeated navigation links, unlabeled-style calendar inputs, locally styled badges, repeated scrollable table shells, handwritten empty states and a repeated Crew heading. Settings also imported loading and request state from Workforce, and the same upload picker was used across feature boundaries.

Crew and Settings now share page links, accessible table regions, long text fields, image uploads, and request feedback. Crew and Attendance share status badges, initials, native date controls through `TextInput`, pagination, and empty states. The legacy platform and administration pages retain their domain-specific renderers. Reuse the canonical components when those pages are in scope. The global sidebar, authentication layouts and vertical Settings navigation remain in place.

### Global module navigation regression

Test the actual sidebar destination and mounted page for every implemented module. Verify direct access, refresh, history navigation, current agency and selected navigation. Crew targets `/crew` and Settings targets `/settings`. Employee administration stays at `/employees` and Settings → People. A disabled module opens an authenticated, agency-scoped availability shell without requesting its gated APIs. Enabled operational pages enforce their current server permissions. Never fall back to an unrelated module because runtime capabilities are missing.

### Shared drawer and Leads form composition

Use `components/ui/UiDrawer.vue` for reusable right-side modal forms. Pass `open`, `title` and `busy`, handle its `close` event, and put actions in its `footer` slot. The native dialog owns modality and focus restoration. Feature parents own draft state, unsaved-change confirmation, API submission, errors and field validation. The Leads create and edit flows share `LeadForm.vue` and the canonical input/button controls. See [Leads developer examples](leads-module.md#shared-vue-components).


### Owner-approved minimal filtering — 2026-12-10

The owner requested removal of filter dropdowns across modules and fewer filters on every page. Keep primary search and essential date/calendar navigation. Preserve lifecycle navigation and compact archive access needed for restoration. Form selects used for entering actual task, employee, payment or other business data remain appropriate. Avoid advanced filtering panels and lookup requests triggered solely by their presence. Existing backend query contracts and authorized context links remain compatible. New modules, including Tasks, must follow this minimal interface.
