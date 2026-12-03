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
