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
        assert.ok(html.includes('href="' + page + '" aria-current="page"'), page);
        assert.match(html, new RegExp(definition.label), page);
        assert.equal((html.match(/aria-current="page"/g) || []).length, 1, page);
        assert.doesNotMatch(html, /<h2>(Crew|Attendance)<\/h2>/, page);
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

test('shared table and status controls expose accessible attendance semantics and initials', async () => {
    const { default: Table } = await server.ssrLoadModule('/resources/js/features/workforce/components/AttendanceTable.vue');
    const name = 'Sample Member';
    const html = await renderToString(createSSRApp(Table, { timezone: 'UTC', rows: [
        { membership_id: 'sample', name, location: 'Office', checked_in_at: '2026-12-07T09:00:00Z' },
    ] }));
    assert.match(html, /role="region" tabindex="0" aria-label="Attendance records"/);
    assert.match(html, /<th scope="row">/);
    assert.match(html, /aria-hidden="true">SM</);
    assert.match(html, /data-tone="warning">.*Checked in/);
    const empty = await renderToString(createSSRApp(Table, { timezone: 'UTC', rows: [] }));
    assert.match(empty, /No attendance records/);
    assert.doesNotMatch(empty, /<table/);
});

test('shared long text field binds its label and validation error', async () => {
    const { default: Textarea } = await server.ssrLoadModule('/resources/js/components/ui/UiTextarea.vue');
    const html = await renderToString(createSSRApp(Textarea, { id: 'reason', label: 'Reason', error: 'Enter a reason.', required: true }));
    assert.match(html, /<label for="reason">Reason/);
    assert.match(html, /aria-invalid="true" aria-describedby="reason-error"/);
    assert.match(html, /id="reason-error".*Enter a reason/);
});

test('disabled Workforce mounts all seven protected availability pages with no feature requests', async () => {
    const { default: Layout } = await server.ssrLoadModule('/resources/js/features/workforce/WorkforceLayout.vue');
    for (const page of Object.keys(workforcePages)) {
        let calls = 0;
        const html = await renderToString(createSSRApp(Layout, {
            page, enabled: false, api: { workforceRequest: () => { calls++; } },
            agency: { id: 'fixture' }, capabilities: [],
        }));
        assert.match(html, /Crew and Attendance are awaiting activation/);
        assert.ok(html.includes('href="' + page + '" aria-current="page"'));
        assert.equal(calls, 0);
        assert.doesNotMatch(html, /Employees|Agency administration/);
    }
});
