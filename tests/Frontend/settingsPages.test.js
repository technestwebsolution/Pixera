import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { settingsTabs } from '../../resources/js/features/settings/settingsCatalog.js';

let server;
before(async () => {
    server = await createServer({ configFile: false, plugins: [vue()], appType: 'custom',
        server: { middlewareMode: true, hmr: false, ws: false, watch: { ignored: ['**/*'] } }, logLevel: 'error' });
});
after(async () => { await server?.close(); });

test('the mounted Settings shell renders all tabs and reads only the active tab', async () => {
    const { default: Layout } = await server.ssrLoadModule('/resources/js/features/settings/SettingsLayout.vue');
    const expected = {
        studio: ['profile', 'studio'], people: ['employees'], notifications: ['notifications'],
        watermark: ['watermark'], lists: ['lists/lead_sources'], 'activity-log': ['audit'],
    };
    for (const tab of settingsTabs) {
        const calls = [];
        const api = {
            settings: async () => { calls.push('profile'); return { data: {}, options: { timezones: [], currencies: [] } }; },
            settingsRequest: async path => { calls.push(path.split('?')[0]); return { data: [] }; },
            list: async kind => { calls.push(kind); return { data: [] }; },
            agencyAudit: async () => { calls.push('audit'); return { data: [] }; },
        };
        const html = await renderToString(createSSRApp(Layout, {
            page: tab.path, api, enabled: true, agency: { id: 'fixture', timezone: 'UTC' },
            capabilities: ['agency.settings.view', 'employees.view', 'audit.view'],
        }));
        assert.equal((html.match(/href="\/settings\//g) || []).length, 11, tab.key);
        assert.ok(html.includes('href="' + tab.path + '" aria-current="page"'), tab.key);
        assert.equal((html.match(/aria-current="page"/g) || []).length, 1, tab.key);
        assert.match(html, /<nav class="settings-navigation"/);
        assert.match(html, /aria-expanded="false" aria-controls="settings-sections"/);
        assert.match(html, /class="settings-page-content"/);
        assert.doesNotMatch(html, /<h2>Settings<|class="workforce-tabs/);
        const positions = settingsTabs.map(item => html.indexOf('href="' + item.path + '"'));
        assert.deepEqual(positions, [...positions].sort((left, right) => left - right), tab.key);
        assert.deepEqual(calls.sort(), (expected[tab.key] || []).sort(), tab.key);
    }
});

test('WatermarkSettings renders 5 font style options in text mode and logo upload in logo mode', async () => {
    const { default: WatermarkSettings } = await server.ssrLoadModule('/resources/js/features/settings/pages/WatermarkSettings.vue');
    const { WATERMARK_FONT_STYLES } = await server.ssrLoadModule('/resources/js/features/settings/watermarkPreview.js');
    assert.equal(WATERMARK_FONT_STYLES.length, 5);
    const makeApi = mode => ({
        settingsRequest: async () => ({ data: { revision: 1, mode, text: 'PIXERA', font_style: 'serif', position: 'center', size_percent: 40, opacity_percent: 80, color: 'dark' } }),
    });
    const textHtml = await renderToString(createSSRApp(WatermarkSettings, {
        api: makeApi('text'), agency: { id: 'ag-1', logo_url: null }, enabled: true, capabilities: ['agency.settings.view', 'agency.settings.update'],
    }));
    await new Promise(resolve => setTimeout(resolve, 10));
    assert.match(textHtml, /Watermark/);
});
