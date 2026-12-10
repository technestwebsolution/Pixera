import assert from 'node:assert/strict';
import { test } from 'node:test';
import { useIdentitySession } from '../../resources/js/composables/useIdentitySession.js';
import { IdentityApiError } from '../../resources/js/services/identityApi.js';
const user = { id: 7, name: 'Synthetic Owner' };
const dashboard = { user, agency: { id: 'synthetic-agency', name: 'Synthetic Studio' }, roles: ['Agency Admin'] };
function makeSession(overrides = {}, initialPath = '/login') {
    const api = { me: async () => ({ data: { user, context: null } }), agencies: async () => ({ data: [{ id: 'synthetic-agency', name: 'Synthetic Studio', membership: 'Agency Admin' }] }), selectAgency: async () => ({}), dashboard: async () => ({ data: dashboard }), logout: async () => ({}), ...overrides };
    return useIdentitySession({ api, enabled: true, initialPath });
}

test('registration completion returns to login without creating authenticated client state', () => { const session = makeSession(); session.registered(); assert.equal(session.page.value, '/login'); assert.equal(session.user.value, null); assert.match(session.notice.value, /created/); });

test('login presents even a sole agency for explicit selection without dashboard access', async () => { let selections = 0; const session = makeSession({ selectAgency: async () => { selections++; } }); await session.authenticated(user); assert.equal(session.page.value, '/agencies'); assert.equal(session.agencies.value.length, 1); assert.equal(session.dashboard.value, null); assert.equal(selections, 0); });

test('dashboard appears only after selection and an actual authorized dashboard response', async () => { const calls = []; const session = makeSession({ selectAgency: async id => { calls.push(id); }, dashboard: async () => { calls.push('dashboard'); return { data: dashboard }; } }); await session.authenticated(user); await session.selectAgency('synthetic-agency'); assert.deepEqual(calls, ['synthetic-agency', 'dashboard']); assert.equal(session.page.value, '/dashboard'); assert.equal(session.dashboard.value.agency.name, 'Synthetic Studio'); });

test('page refresh restores context through server requests before revealing dashboard', async () => { const session = makeSession({ me: async () => ({ data: { user, context: { agency_id: 'synthetic-agency' } } }) }, '/dashboard'); assert.equal(session.checking.value, true); assert.equal(session.dashboard.value, null); await session.restore(); assert.equal(session.page.value, '/dashboard'); assert.equal(session.checking.value, false); });

test('session expiry removes identity and protected content', async () => { const session = makeSession({ dashboard: async () => { throw new IdentityApiError(401, 'Unauthenticated.'); } }); await session.authenticated(user); await session.selectAgency('synthetic-agency'); assert.equal(session.user.value, null); assert.equal(session.dashboard.value, null); assert.equal(session.page.value, '/login'); });

test('logout clears protected views and confirms success only after the server response', async () => { let finish; const wait = new Promise(resolve => { finish = resolve; }); const session = makeSession({ logout: async () => wait }); await session.authenticated(user); const pending = session.logout(); assert.equal(session.user.value, null); assert.equal(session.notice.value, ''); finish({}); await pending; assert.match(session.notice.value, /signed out/); });

test('network logout failure is not presented as confirmed sign-out', async () => { const session = makeSession({ logout: async () => { throw new IdentityApiError(0, 'Network unavailable.'); } }); await session.authenticated(user); await session.logout(); assert.equal(session.logoutFailed.value, true); assert.equal(session.dashboard.value, null); assert.doesNotMatch(session.notice.value, /signed out/); });

test('an old identity refresh cannot restore identity after logout', async () => { let finish; const wait = new Promise(resolve => { finish = resolve; }); const session = makeSession({ me: async () => wait }); const pending = session.restore(); await session.logout(); finish({ data: { user, context: { agency_id: 'synthetic-agency' } } }); await pending; assert.equal(session.user.value, null); assert.equal(session.dashboard.value, null); assert.equal(session.page.value, '/login'); });

test('duplicate agency submits are suppressed while the first request is processing', async () => { let finish; const wait = new Promise(resolve => { finish = resolve; }); let writes = 0; const session = makeSession({ selectAgency: async () => { writes++; return wait; } }); await session.authenticated(user); const pending = session.selectAgency('synthetic-agency'); await session.selectAgency('synthetic-agency'); assert.equal(writes, 1); finish({}); await pending; });

test('personal Notifications preserves the authenticated workspace without an agency capability', async () => {
    let reads = 0;
    const workspace = { agency: dashboard.agency, roles: ['Agency Admin'], capabilities: [] };
    const session = makeSession({ me: async () => { reads++; return { data: { user, context: { agency_id: dashboard.agency.id }, workspace } }; } }, '/settings/notifications');
    await session.restore();
    session.navigate('/settings/notifications');
    assert.equal(session.page.value, '/settings/notifications');
    assert.equal(session.user.value.id, user.id);
    assert.equal(session.dashboard.value.agency.id, dashboard.agency.id);
    assert.equal(reads, 1);
});
