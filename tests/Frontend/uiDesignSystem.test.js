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
