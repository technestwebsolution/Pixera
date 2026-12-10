import test from 'node:test';
import assert from 'node:assert/strict';
import { effectScope, nextTick, reactive } from 'vue';
import { useDashboardSummary } from '../../resources/js/features/dashboard/useDashboardSummary.js';

const settle = async () => { await nextTick(); await Promise.resolve(); };
function fixture(overrides = {}) {
    const calls = [];
    const props = reactive({
        agency: { id: 'agency-a' }, capabilities: ['projects.view', 'clients.view'],
        bookingsEnabled: true, clientsEnabled: true,
        api: {
            projectsRequest: async (...args) => { calls.push(['events', ...args]); return { data: { shoots: 0, today: [] } }; },
            clientsRequest: async (...args) => { calls.push(['clients', ...args]); return { data: { total: 2 } }; },
        }, ...overrides,
    });
    const scope = effectScope();
    const summary = scope.run(() => useDashboardSummary(props));
    return { props, calls, scope, summary };
}

test('Dashboard combines real module summaries and changes the shoot period without reloading Clients', async () => {
    const { summary, calls, scope } = fixture();
    await settle();
    assert.deepEqual(summary.values.value, { shoots: 0, clients: 2, revenue: null, pending: null });
    assert.deepEqual(summary.today.value, []);
    assert.deepEqual(summary.states.value, { shoots: 'ready', clients: 'ready', revenue: 'unavailable', pending: 'unavailable' });
    await summary.loadBookings('Weekly');
    assert.equal(calls.filter(call => call[0] === 'clients').length, 1);
    assert.equal(calls.filter(call => call[0] === 'events').length, 2);
    assert.match(calls.at(-1)[1], /period=Weekly/);
    assert.ok(calls.every(call => call[4] === 'agency-a'));
    scope.stop();
});

test('disabled or unauthorized Dashboard summaries issue no business requests', async () => {
    for (const overrides of [{ capabilities: [] }, { bookingsEnabled: false, clientsEnabled: false }]) {
        const { summary, calls, scope } = fixture(overrides);
        await settle();
        assert.equal(calls.length, 0);
        assert.deepEqual(summary.states.value, { shoots: 'unavailable', clients: 'unavailable', revenue: 'unavailable', pending: 'unavailable' });
        assert.equal(summary.values.value.shoots, null);
        scope.stop();
    }
});

test('failed Dashboard reads remain unavailable values rather than fabricated zero counts', async () => {
    const { summary, scope } = fixture({ api: {
        projectsRequest: async () => { throw Error('Unavailable'); },
        clientsRequest: async () => { throw Error('Unavailable'); },
    } });
    await settle();
    assert.deepEqual(summary.states.value, { shoots: 'error', clients: 'error', revenue: 'unavailable', pending: 'unavailable' });
    assert.deepEqual(summary.values.value, { shoots: null, clients: null, revenue: null, pending: null });
    scope.stop();
});

test('late Dashboard responses cannot replace the newly selected tenant summary', async () => {
    const pending = [];
    const { props, summary, scope } = fixture({ api: {
        projectsRequest: (...args) => new Promise(resolve => pending.push({ kind: 'events', args, resolve })),
        clientsRequest: (...args) => new Promise(resolve => pending.push({ kind: 'clients', args, resolve })),
    } });
    props.agency = { id: 'agency-b' };
    await nextTick();
    assert.equal(pending.length, 4);
    assert.ok(pending.slice(0, 2).every(call => call.args[4].aborted));
    pending[2].resolve({ data: { shoots: 3, today: [] } });
    pending[3].resolve({ data: { total: 4 } });
    await settle();
    pending[0].resolve({ data: { shoots: 90, today: [] } });
    pending[1].resolve({ data: { total: 99 } });
    await settle();
    assert.equal(summary.values.value.shoots, 3);
    assert.equal(summary.values.value.clients, 4);
    scope.stop();
    assert.ok(pending.every(call => call.args[4].aborted));
});
