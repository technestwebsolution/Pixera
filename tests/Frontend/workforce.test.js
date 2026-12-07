import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createIdentityApi } from '../../resources/js/services/identityApi.js';
import { workforcePages } from '../../resources/js/features/workforce/routes.js';

let server;
before(async () => {
    server = await createServer({ configFile: false, plugins: [vue()], appType: 'custom',
        server: { middlewareMode: true, hmr: false, ws: false, watch: { ignored: ['**/*'] } }, logLevel: 'error' });
});
after(async () => { await server?.close(); });

test('all seven routed pages render their active tab and call only the selected scoped endpoint', async () => {
    const { default: Layout } = await server.ssrLoadModule('/resources/js/features/workforce/WorkforceLayout.vue');
    const endpoints = ['crew/schedule?', 'crew/day?', 'crew/requests', 'attendance/today',
        'attendance/month?', 'leave?', 'holidays?'];
    for (const [index, [page, definition]] of Object.entries(workforcePages).entries()) {
        const calls = [];
        const api = { workforceRequest: async (...args) => { calls.push(args); return { data: null }; } };
        const html = await renderToString(createSSRApp(Layout, {
            page, api, agency: { id: 'fixture', timezone: 'Asia/Kolkata' },
            capabilities: Object.values(workforcePages).map(item => item.permission),
        }));
        assert.ok(html.includes('href="' + page + '" aria-current="page">' + definition.label), page);
        assert.equal(calls.length, 1, page);
        assert.ok(calls[0][0].startsWith(endpoints[index]), page);
        assert.equal(calls[0][3], 'fixture');
    }
});

test('Workforce transport sends the captured agency with cookies and CSRF', async () => {
    const calls = [];
    const api = createIdentityApi({
        enabled: true, cookie: () => 'XSRF-TOKEN=test',
        fetchImpl: async (path, init) => { calls.push([path, init]); return new Response(null, { status: 204 }); },
    });
    await api.workforceRequest('attendance/in', 'POST', { session: 'fixture' }, 'selected-agency');
    assert.equal(calls[0][0], '/sanctum/csrf-cookie');
    assert.equal(calls[1][0], '/api/v1/workforce/attendance/in');
    assert.equal(calls[1][1].headers['X-Pixera-Agency'], 'selected-agency');
    assert.equal(calls[1][1].headers['X-XSRF-TOKEN'], 'test');
    assert.equal(calls[1][1].credentials, 'same-origin');
    assert.throws(() => api.workforceRequest('../auth/session', 'GET', undefined, 'selected-agency'));
});
