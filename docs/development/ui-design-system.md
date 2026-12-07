# Pixera UI design system

This guide describes the shared Vue components and CSS tokens currently implemented. The public entry point remains `resources/js/app.js`; feature pages stay lazy loaded through `App.vue`. Shared presentation primitives live in `resources/js/components/ui`, the studio shell lives in `resources/js/layouts` and `resources/js/components/layout`, and feature behavior remains in its feature directory.

## Token source

`resources/css/app.css` is the only design-token source. `:root` defines the monochrome palette, spacing, radii, control height, typography roles, line heights, transitions and weights. The `@theme inline` block exposes the palette and `tablet` (64rem) and `mobile` (42.5rem) breakpoints to Tailwind. Do not add per-page color or typography systems.

### Responsive typography roles

Values are rem-based (16px root) and reduced only at the tablet/mobile breakpoints:

| Role | Desktop | Tablet | Mobile |
| --- | ---: | ---: | ---: |
| Display heading | 36px | 32px | 28px |
| Page heading | 30px | 28px | 24px |
| Section heading | 22px | 20px | 18px |
| Card heading | 18px | 17px | 16px |
| Modal heading | 22px | 20px | 20px |
| Drawer heading | 24px | 22px | 20px |
| Subtitle / body | 15px | 15px | 14px |
| Label | 14px | 14px | 14px |
| Input | 15px | 15px | 16px |
| Button / navigation / table cell / tabs | 14px | 14px | 14px |
| Table heading | 13px | 13px | 13px |
| Badge / caption | 12px | 12px | 12px |
| Metric | 32px | 28px | 26px |

Use semantic variables (`--type-page-heading`, `--type-body`, and so on) instead of copying values. `--control-height` is 44px. Common icon sizes use `--icon-small`, `--icon-default`, `--icon-navigation` and `--icon-sidebar`. Spacing uses `--space-1` through `--space-8`, plus `--space-10` and `--space-12` (4, 8, 12, 16, 20, 24, 28, 32, 40, 48px). The shared workspace widths and spacing are in `--studio-sidebar-width`, `--studio-sidebar-compact-width`, `--studio-sidebar-gap`, and `--studio-content-width`. Quotation documents and imported PDF canvases intentionally keep document-specific print/preview typography and are not application UI.

## Shared component inventory

Import from the actual SFC path shown below. Props/events listed here match the current component source. Native attributes fall through where the component uses them; do not assume a prop not listed here.

| Component | Props / model | Events and slots | Responsibility |
| --- | --- | --- | --- |
| `UiButton` | `variant` (`primary`, `secondary`, `outline`, `ghost`, `destructive`, `icon`, `tile`), `disabled`, `loading`, `type` | Native button events; default slot; exposes `focus()` | Common action states and busy semantics |
| `TextInput` | required `id`, `label`; `type`, `error`; string `v-model` | Native input events/attributes; `trailing` slot; exposes `focus()` | Labeled input, error relationship and trailing control |
| `PasswordInput` | required `id`; `label`, `error`; string `v-model` | Native input attributes/events | Password visibility and labeled input |
| `UiTextarea` | required `id`, `label`; `error`; string `v-model` | Native textarea attributes/events | Labeled multiline input |
| `UiSelect` | required `id`, `label`; `error`, `disabled`; `v-model` | Native select events; option default slot | Labeled choice control |
| `UiFileUpload` | `label`, `accept`, `disabled`, `error` | `select(file)` event | Labeled file selection |
| `UiImageUpload` | `label`, `limit`, `busy` | `file(file)` event | Local JPEG/PNG/WebP selection with size validation |
| `UiCard` | — | Default slot | Standard card surface |
| `UiDataTable` | required `label`; `calendar` | Table markup default slot | Scrollable, named table region |
| `UiPageLink` | required `href`; `active`, `disabled` | `navigate(href)` event; default slot | Same-app section navigation |
| `UiStatusBadge` | `tone`: `neutral`, `success`, `warning`, `error` | Default slot | Semantic status display |
| `UiPerson` | required `name` | — | Person initials and visible name |
| `EmptyState` | required `title`, `description`; `icon` (default `folder`) | Default slot | Honest empty-state presentation |
| `UiRequestState` | `loading`, `error` | — | Request loading/error feedback |
| `LoadingIndicator` | — | — | Shared spinner |
| `FormError` | required `id`; `message` | — | Alert text linked to its field |
| `UiPageHeader` | required `title`; `eyebrow`, `description` | `actions` slot | Single workspace page heading |
| `UiSectionHeader` | required `title`; `eyebrow`, `description`, `headingId`, `level` (`h2`/`h3`) | `actions` slot | Section heading with correct heading level |
| `UiDrawer` | `open`, `title`, `busy` | `close` event; default and `footer` slots | Responsive native modal drawer and focus restoration |
| `ConfirmDialog` | `open`, `message`, `working` | `confirm`, `cancel` events | Native confirmation dialog and focus restoration |
| `ListPagination` | `meta`, `loading` | `page(pageNumber)` event | Previous/next controls and page summary |
| `UiRepeatableFields` | `items`, `label`, `disabled` | `add`, `remove(index)`, `move(index, direction)`; default slot receives `{ item, index }` | Reorderable repeated fields |
| `UiImageUpload`, `UiDocumentPreview`, `UiPdfFieldMapper` | Feature-specific APIs in their SFCs | Feature-specific | Specialized media/document controls; they do not replace generic fields or actions |

Other UI SFCs include `AppIcon`, `UiImageUpload`, `UiDocumentPreview`, `UiPdfFieldMapper`, `UiRepeatableFields`, `UiFileUpload`, `UiRequestState`, `UiStatusBadge`, `UiPerson`, `UiPageLink`, `UiDataTable`, `UiCard`, `UiDrawer`, `ConfirmDialog`, `ListPagination`, `LoadingIndicator`, `FormError`, `EmptyState`, `PasswordInput`, `TextInput`, `UiTextarea`, and `UiSelect`. Check the current SFC before relying on details not listed in the table.

## Practical Vue composition

### Page heading and actions

```vue
<script setup>
import UiButton from '../../components/ui/UiButton.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
</script>

<template>
    <UiPageHeader title="Clients" description="Manage studio relationships.">
        <template #actions><UiButton @click="createClient">Add client</UiButton></template>
    </UiPageHeader>
</template>
```

### Form fields and server errors

```vue
<script setup>
import { ref } from 'vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
const name = ref('');
const kind = ref('studio');
</script>

<template>
    <TextInput id="client-name" v-model="name" label="Name" :error="errors.name" autocomplete="organization" />
    <UiSelect id="client-kind" v-model="kind" label="Type" :error="errors.kind">
        <option value="studio">Studio</option>
        <option value="planner">Planner</option>
    </UiSelect>
</template>
```

The consuming feature owns draft state, API requests, tenant scope and server messages. A UI component's validation feedback improves accessibility; it does not replace server validation or authorization.

### Section and table

```vue
<UiCard>
    <UiSectionHeader title="Members" description="People in this studio." />
    <UiDataTable label="Studio members">
        <thead><tr><th scope="col">Name</th><th scope="col">Status</th></tr></thead>
        <tbody><tr v-for="member in members" :key="member.id">
            <th scope="row"><UiPerson :name="member.name" /></th>
            <td><UiStatusBadge>{{ member.status }}</UiStatusBadge></td>
        </tr></tbody>
    </UiDataTable>
</UiCard>
```

### Drawer composition

```vue
<UiDrawer :open="drawerOpen" title="Edit client" :busy="saving" @close="drawerOpen = false">
    <ClientForm v-model="draft" :errors="errors" />
    <template #footer>
        <UiButton variant="secondary" :disabled="saving" @click="drawerOpen = false">Cancel</UiButton>
        <UiButton :loading="saving" @click="save">Save</UiButton>
    </template>
</UiDrawer>
```

## Changing the system safely

- To change a color, font size, spacing, radius, focus ring, control height or interaction timing, edit the corresponding token/rule in `resources/css/app.css` and verify representative light/dark surfaces and responsive layouts.
- To change every common button, update `UiButton.vue` and its shared `.button*` rules. Keep specialized canvas manipulation controls in their feature component.
- To add a primitive, first check `resources/js/components/ui` for an existing equivalent. Give the new SFC a bounded presentation responsibility, explicit props, typed-by-convention event payloads, slots for caller content and `v-model` only for editable values. Keep API calls and domain rules in features. Add a rendered component test and add it to the showcase and this inventory.
- A new feature page uses the existing shell/layout and established module API pattern; it must not establish a new palette, heading scale, button or field CSS. Keep feature pages lazy-loaded, responsive and honest about unavailable data.
- The development-only showcase is `/?preview=components` when Vite is in development mode. `App.vue` gates all previews behind `import.meta.env.DEV`; production has no component-showcase route and the showcase makes no API requests.

## Browser-route and page coverage inventory

At the inventory on 2026-12-07, the repository contains **100 Vue SFCs** (`rg --files resources/js | rg '\.vue$'`). The list below covers every registered first-party browser page route from `php artisan route:list --json`; routes supplied by infrastructure or file storage are called out separately. `App.vue` maps related URLs to one lazy-loaded page/workspace. Table rows, feature components and forms are composed from the shared UI library to varying degrees; this is not a claim that every legacy feature-specific selector has been replaced.

| Browser URL(s) | Mounted page/layout | Shared composition and status | Responsive/browser evidence |
| --- | --- | --- | --- |
| `/`, `/login` | `LoginPage` | Existing authentication form and `DashboardLayout`-independent auth shell; form token baseline retained | Source responsive CSS only; authenticated screenshots not captured |
| `/register` | `RegisterPage` | Existing auth form and shared controls where used | Source responsive CSS only; no screenshot |
| `/activate`, `/accept-invitation`, `/forgot-password`, `/reset-password`, `/verify-email`, `/verify-email/{id}/{hash}` | `IdentityLifecyclePage` | One lifecycle page selected by path; auth/lifecycle gates unchanged | Source review only; no screenshot |
| `/agencies` | `AgencySelector` | `UiCard`, `UiButton`, existing selector | Source review only; no screenshot |
| `/dashboard` | `DashboardLayout` + `DashboardPage` | New `UiPageHeader`; dashboard sections use `UiSectionHeader`, `UiCard`, `UiButton`, status/person primitives | CSS and SSR tests; actual browser viewport checks unavailable |
| `/employees`, `/employees/create`, `/employees/invitations`, `/roles`, `/roles/create` | `DashboardLayout` + `AdministrationPage` | Existing administration forms/table and shared shell; actions remain capability-gated | Source review only; no screenshot |
| `/leads`, `/leads/{lead}`, `/leads/follow-ups`, `/leads/follow-ups/{lead}` | `DashboardLayout` + `LeadsWorkspace` | `UiButton`, `UiDrawer`, `UiDataTable`, fields, badges, person and empty state used by feature | Source review and bundle compile; no screenshot |
| `/clients`, `/clients/{client}` | `DashboardLayout` + `ClientsWorkspace` | `UiButton`, `UiDrawer`, `UiDataTable`, `UiPerson`, status, fields and request states | Source review and bundle compile; no screenshot |
| `/quotations`, `/quotations/new`, `/quotations/{quotation}`, `/quotations/{quotation}/edit`, `/quotations/import`, `/quotations/templates`, `/quotations/templates/new`, `/quotations/templates/{template}/edit` | `DashboardLayout` + `QuotationsWorkspace` | Shared forms, buttons, cards, table, drawer, data states; quotation PDF is a deliberate document typography exception | CSS/source review only; no screenshot |
| `/crew`, `/crew/one-day`, `/crew/freelancer-requests`, `/crew/attendance`, `/crew/attendance/month`, `/crew/attendance/leave`, `/crew/attendance/holidays` | `DashboardLayout` + `WorkforceLayout` and selected Workforce page | Shared forms, actions, cards, date controls, table, badges, people, pagination, empty/request states; active path selects one page | CSS/source review only; no screenshot |
| `/settings`, `/settings/studio`, `/settings/agency`, `/settings/plan`, `/settings/referrals`, `/settings/people`, `/settings/notifications`, `/settings/watermark`, `/settings/lists`, `/settings/google-drive`, `/settings/import`, `/settings/ai-assistant`, `/settings/activity-log` | `DashboardLayout` + `SettingsLayout` and selected Settings page | Vertical navigation preserved; shared fields, buttons, cards, request states and drawers where supported; unavailable integrations remain gated | CSS/source review only; no screenshot |
| `/platform/login` | `PlatformApp` + `PlatformLoginPage` or disabled state | Shared auth/button/card primitives | Scoped stylesheet moved to `app.css`; no screenshot |
| `/platform/dashboard`, `/platform/agencies`, `/platform/audit`, `/platform/settings`, `/platform/agencies/{uuid}` | `PlatformApp` when `platform.enabled` is true | Platform runtime flag controls Laravel route registration; these routes were not present in the current route list and are not represented as live mounted pages | Not registered in this runtime; no browser check |

The current route list also includes `/horizon/{view?}`, `/sanctum/csrf-cookie`, `/storage/{path}`, and `/up`; these are infrastructure endpoints, not Vue business pages. The current output did not include gated Platform administration pages. No business module, runtime flag, API, database or record was changed for the UI standardization.

The 100-SFC source inventory spans `App.vue`; `components/auth`, `components/dashboard`, `components/layout`, `components/ui`; `features/administration`, `features/auth`, `features/clients`, `features/dashboard`, `features/leads`, `features/platform`, `features/quotations`, `features/settings`, `features/workforce`; `layouts`; and development-only `previews`. The route map above is the mounted page inventory; feature-local components are included by their owning workspace rather than listed as routes.

### Current verification boundary

Automated SSR tests cover the shared page/section headers, button variants and loading/disabled output, field label/error output, showcase gating and responsive token definitions. The app source was compiled with the production Vite build. These checks do **not** establish live browser behavior, visual acceptance, 200% zoom, touch behavior, absence of page overflow, actual navigation, or every form interaction. The CUA browser inventory returned `Browsers: Local browser access is unavailable for this chat`; no screenshot or authenticated-page claim is made. When browser access is restored, test `/login`, `/dashboard`, each module path above, the component preview, viewport widths 1920/1440/1280/1024/768/430/390/320, browser zoom at 200%, keyboard focus, dialogs, and page-level horizontal overflow. Verify wide tables and calendars scroll within their containers.
