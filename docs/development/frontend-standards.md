# Pixera Vue frontend standards

Status: **PROPOSED / provisional Phase 0.5 conventions, pending approval**. [ADR-003](../architecture/decisions/ADR-003-laravel-vue-api-first.md) fixes same-repository Vue and versioned APIs. Vue itself is not installed; this guide installs/scaffolds nothing and does not choose additional packages.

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

Vue version, router, store library, JavaScript versus TypeScript, UI toolkit, i18n package and frontend test runner remain Open Questions. Default to the least new tooling justified by a reviewed task; no dependency is implicitly selected by a folder or example.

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

No test runner, browser download, UI package or Vue component is created here. Link the chosen runner/browser/version/accessibility evidence into [Ready/Done](definition-of-done.md) after approval.
