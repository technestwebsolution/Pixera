import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { after, before, test } from 'node:test';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';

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
        id: 'studio-name', label: 'Studio name', modelValue: 'Synthetic studio', error: 'Enter a valid name.',
    });

    assert.match(html, /<label for="studio-name">Studio name<\/label>/);
    assert.match(html, /value="Synthetic studio"/);
    assert.match(html, /aria-invalid="true" aria-describedby="studio-name-error"/);
    assert.match(html, /id="studio-name-error" class="field-error" role="alert">Enter a valid name/);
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
});

test('event draft form uses the approved Event title and shared field sections', async () => {
 const html = await render('features/bookings/components/EventForm.vue', { modelValue: { title: '', location: '', description: '', shoots:[], deliverables:[], include_pricing:false } });
 assert.match(html, /Event title/);
 assert.match(html, /Primary venue/);
 assert.doesNotMatch(html, /Project title/);
});
