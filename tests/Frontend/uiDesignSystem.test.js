import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { after, before, test } from 'node:test';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createWorkspaceHistory, parentPage } from '../../resources/js/composables/workspaceHistory.js';

let server;

before(async () => {
    server = await createServer({
        configFile: false,
        plugins: [vue()],
        server: { middlewareMode: true, hmr: false, ws: false, watch: { ignored: ['**/*'] } },
        appType: 'custom',
        logLevel: 'error',
    });
});

after(async () => { await server?.close(); });

async function render(component, props = {}, slots = {}) {
    const { default: loaded } = await server.ssrLoadModule(`/resources/js/${component}`);

    return renderToString(createSSRApp({ render: () => h(loaded, props, slots) }));
}

test('shared page and section headings preserve heading levels and optional content', async () => {
    const page = await render('components/ui/UiPageHeader.vue', {
        eyebrow: 'Synthetic workspace', title: 'Clients', description: 'Manage studio relationships.',
    });
    const section = await render('components/ui/UiSectionHeader.vue', {
        title: 'Details', level: 'h3', headingId: 'details-heading',
    });

    assert.match(page, /<header class="studio-page-heading ui-page-header">/);
    assert.match(page, /<h1 class="ui-page-title">Clients<\/h1>/);
    assert.match(page, /Manage studio relationships/);
    assert.match(section, /<h3 id="details-heading">Details<\/h3>/);
    assert.doesNotMatch(section, /<h2/);
});

test('the mobile navigation trigger is a keyboard-accessible button linked to the sidebar', async () => {
    const html = await render('layouts/DashboardLayout.vue', { agencyName: 'Test studio' });
    assert.match(html, /<button[^>]+aria-label="Open navigation"[^>]+aria-expanded="false"[^>]+aria-controls="studio-sidebar"/);
    assert.match(html, /<aside id="studio-sidebar"/);
});

test('the workspace offers one Back button even when the page owns its heading', async () => {
    for (const currentPath of ['/clients', '/dashboard', '/galleries/abc']) {
        const html = await render('layouts/DashboardLayout.vue', {
            currentPath, hidePageHeading: currentPath.startsWith('/galleries'), canGoBack: true,
        });
        const labels = [...html.matchAll(/<button\b[^>]*>(.*?)<\/button>/gs)]
            .map(match => match[1].replace(/<[^>]+>/g, '').trim());
        assert.equal(labels.filter(label => label === 'Back').length, 1, currentPath);
    }
});

test('direct links return to an authorized parent or dashboard', () => {
    const capabilities = ['dashboard.view', 'clients.view', 'projects.view', 'quotations.view', 'attendance.view'];
    assert.equal(parentPage('/clients/abc?section=activity', capabilities), '/clients');
    assert.equal(parentPage('/events/abc/crew', capabilities), '/events');
    assert.equal(parentPage('/quotations/templates/new', capabilities), '/quotations/templates');
    assert.equal(parentPage('/crew/attendance/month', capabilities), '/crew/attendance');
    assert.equal(parentPage('/crew/attendance', capabilities), '/dashboard');
    assert.equal(parentPage('/dashboard', capabilities), undefined);
});

test('Back ignores sign-in, cross-studio history and repeated search changes', () => {
    const location = new URL('https://studio.test/login');
    const entries = [];
    const history = {
        pushState(state, _, path) { this.state = state; entries.push(path); location.href = new URL(path, location); },
        replaceState(state, _, path) { this.state = state; entries[entries.length - 1] = path; location.href = new URL(path, location); },
        back() { entries.pop(); location.href = new URL(entries.at(-1), location); },
    };
    const navigation = createWorkspaceHistory({ location, history, scrollTo() {} });
    navigation.record('/clients', 'one');
    assert.equal(navigation.hasPrevious('one'), false);
    navigation.record('/clients?search=studio', 'one');
    navigation.record('/leads', 'one');
    assert.equal(navigation.hasPrevious('two'), false);
    navigation.back('one', '/dashboard', () => assert.fail('Expected previous workspace page'));
    assert.deepEqual(entries, ['/clients?search=studio']);
    navigation.back('two', '/dashboard', path => navigation.record(path, 'two'));
    assert.deepEqual(entries, ['/dashboard']);
});

test('shared buttons expose supported variants and loading or disabled semantics', async () => {
    const { default: Button } = await server.ssrLoadModule('/resources/js/components/ui/UiButton.vue');
    const html = await renderToString(createSSRApp({
        render: () => h('div', [
            h(Button, { variant: 'outline' }, { default: () => 'Outline' }),
            h(Button, { variant: 'destructive', loading: true }, { default: () => 'Delete' }),
            h(Button, { variant: 'tile', disabled: true }, { default: () => 'Coming soon' }),
            h(Button, { variant: 'icon', 'aria-label': 'Close' }, { default: () => '×' }),
        ]),
    }));

    assert.match(html, /class="button button-outline"/);
    assert.match(html, /disabled aria-busy="true" class="button button-destructive"/);
    assert.match(html, /disabled class="button button-tile"/);
    assert.match(html, /class="button button-icon" aria-label="Close"/);
});

test('shared fields bind accessible labels and server validation feedback', async () => {
    const html = await render('components/ui/TextInput.vue', {
        id: 'studio-name', label: 'Studio name', required: true, modelValue: 'Synthetic studio', error: 'Enter a valid name.',
    });

    assert.match(html, /<label for="studio-name">Studio name \(Required\)<\/label>/);
    assert.match(html, /value="Synthetic studio"/);
    assert.match(html, /aria-invalid="true" aria-describedby="studio-name-error"/);
    assert.match(html, /id="studio-name-error" class="field-error" role="alert">Enter a valid name/);
});

test('shared optional selectors and text areas identify empty values without errors', async () => {
    for (const component of ['UiSelect', 'UiTextarea']) {
        const html = await render('components/ui/' + component + '.vue', { id: 'details', label: 'Details', modelValue: '' });
        assert.match(html, /<label for="details">Details \(Optional\)<\/label>/);
        assert.doesNotMatch(html, /aria-invalid="true"|\srequired[\s>]/);
    }
});

test('pagination shows counts without redundant navigation and keeps earlier pages reachable', async () => {
    const pagination = meta => render('components/ui/ListPagination.vue', { meta });
    const empty = await pagination({ total: 0, current_page: 1, last_page: 1 });
    const single = await pagination({ total: 1, current_page: 1, last_page: 1 });
    const multiple = await pagination({ total: 25, current_page: 1, last_page: 2 });
    const removed = await pagination({ total: 0, current_page: 2, last_page: 1 });

    assert.doesNotMatch(empty, /admin-pagination/);
    assert.match(single, /1 record/);
    assert.doesNotMatch(single, /<button/);
    assert.match(multiple, /Page 1 of 2/);
    assert.match(multiple, /Next/);
    assert.match(removed, /Previous/);
});

test('document preview starts in fit mode with named controls and the first page selected', async () => {
    const html = await render('components/ui/UiDocumentPreview.vue', { pages: 3 });
    assert.match(html, /aria-label="Previous page"/);
    assert.match(html, /aria-label="Next page"/);
    assert.match(html, /1 \/ 3/);
    assert.match(html, /<option value="fit" selected>Fit width/);
});

test('development showcase uses actual shared components and remains behind the development preview gate', async () => {
    const html = await render('previews/ComponentShowcase.vue');
    const app = await readFile(new URL('../../resources/js/App.vue', import.meta.url), 'utf8');

    for (const text of ['Shared component showcase', 'Outline', 'Studio name', 'Dialogs and drawers', 'No preview data']) {
        assert.ok(html.includes(text), text);
    }
    assert.match(app, /import\.meta\.env\.DEV && new URLSearchParams\(window\.location\.search\)\.has\('preview'\)/);
    assert.match(app, /const DevelopmentPreview = import\.meta\.env\.DEV/);
});

test('central typography and responsive controls use the documented design tokens', async () => {
    const css = await readFile(new URL('../../resources/css/app.css', import.meta.url), 'utf8');
    for (const token of [
        '--type-display-heading', '--type-page-heading', '--type-section-heading', '--type-card-heading',
        '--type-modal-heading', '--type-drawer-heading', '--type-subtitle', '--type-body', '--type-label',
        '--type-input', '--type-button', '--type-navigation', '--type-table-heading', '--type-table-cell',
        '--type-tabs', '--type-badge', '--type-caption', '--type-metric', '--space-12',
    ]) {
        assert.ok(css.includes(token), token);
    }
    assert.match(css, /@media \(max-width: 64rem\)/);
    assert.match(css, /@media \(max-width: 42\.5rem\)/);
    assert.match(css, /min-height: var\(--control-height\)/);
    assert.match(css, /--primary:\s*#281e1a;/);
    assert.match(css, /--accent:\s*#c5a787;/);
    assert.match(css, /--background:\s*#faf8f6;/);
});

test('event draft form uses the approved Event title and shared field sections', async () => {
 const html = await render('features/bookings/components/EventForm.vue', { modelValue: { title: '', location: '', description: '', shoots:[], deliverables:[], include_pricing:false } });
 assert.match(html, /Event title/);
 assert.match(html, /Primary venue/);
 assert.doesNotMatch(html, /Project title/);
});

test('PixeraBrand renders the horizontal logo image with accessible text and light container on dark panels', async () => {
    const standard = await render('components/layout/PixeraBrand.vue');
    const onDark = await render('components/layout/PixeraBrand.vue', { light: true });

    assert.match(standard, /<div class="brand">/);
    assert.match(standard, /<img[^>]+class="brand-logo"/);
    assert.match(standard, /<img[^>]+alt="Pixera — Your stories\. In focus\."/);
    assert.match(standard, /<img[^>]+src="[^"]*pixera-logo-horizontal\.png"/);
    assert.match(onDark, /<div class="brand brand-light">/);
    assert.match(onDark, /<img[^>]+class="brand-logo"/);
});

test('ShareGalleryModal omits Link validity selector and exposes full-fit gallery image styles', async () => {
    const modal = await render('features/galleries/components/ShareGalleryModal.vue', {
        open: false,
        canManage: true,
        galleryApi: { getGallery: async () => ({ data: { grants: [] } }) },
        gallery: { id: 'gal-1', title: 'Synthetic Gala', status: 'published', full_gallery_enabled: true },
    });
    const css = await readFile(new URL('../../resources/css/app.css', import.meta.url), 'utf8');

    assert.doesNotMatch(modal, /Link validity/);
    assert.doesNotMatch(modal, /share-expiry-select/);
    for (const rule of [
        /\.gallery-reference-photo-frame img \{[^}]*object-fit:\s*contain/,
        /\.gallery-cover-img \{[^}]*object-fit:\s*contain/,
        /\.guest-hero-cover \{[^}]*object-fit:\s*contain/,
        /\.guest-thumb-img \{[^}]*object-fit:\s*contain/,
        /\.selfie-preview-img \{[^}]*object-fit:\s*contain/,
        /\.share-modal-thumb \{[^}]*object-fit:\s*contain/,
    ]) {
        assert.match(css, rule);
    }
});

test('SettingsPanel disables contact email by default with an Edit toggle and GuestGalleryPage omits biometric consent UI', async () => {
    const settingsHtml = await render('features/administration/components/SettingsPanel.vue', {
        canEdit: true,
        busy: false,
        errors: {},
        options: { timezones: ['UTC'], currencies: ['INR'] },
        data: { name: 'InviteGrams', contact_email: 'studio@example.test', phone: '7984854849', timezone: 'UTC' },
    });
    const guestSource = await readFile(new URL('../../resources/js/features/guestGallery/pages/GuestGalleryPage.vue', import.meta.url), 'utf8');
    const createModalHtml = await render('features/galleries/components/CreateGalleryModal.vue', { open: false });
    const galleryDetailSource = await readFile(new URL('../../resources/js/features/galleries/pages/GalleryDetailPage.vue', import.meta.url), 'utf8');
    const indexingCardSource = await readFile(new URL('../../resources/js/features/administration/components/FaceIndexingProgressCard.vue', import.meta.url), 'utf8');

    const emailInput = settingsHtml.match(/<input[^>]*id="settings-contact_email"[^>]*>/)?.[0] || '';
    assert.match(emailInput, /\bdisabled\b/);
    assert.match(emailInput, /value="studio@example\.test"/);
    assert.match(settingsHtml, /<button[^>]*aria-label="Edit contact email"[^>]*>Edit<\/button>/);
    assert.doesNotMatch(guestSource, /Consent to selfie search|Withdraw biometric consent|Request biometric erasure|Biometric erasure/i);
    assert.doesNotMatch(createModalHtml, /Authorize studio biometric indexing|biometric/i);
    assert.doesNotMatch(galleryDetailSource, /Authorize studio biometric indexing/i);
    assert.doesNotMatch(indexingCardSource, /authorize biometric indexing/i);
});
