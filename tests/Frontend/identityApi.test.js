import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createIdentityApi, IdentityApiError } from '../../resources/js/services/identityApi.js';
const json = (body, status = 200) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

test('disabled runtime performs no network request or fake success', async () => {
    let calls = 0;
    const api = createIdentityApi({ enabled: false, fetchImpl: async () => { calls++; return json({}); } });
    await assert.rejects(api.register({}), error => error.status === 503);
    assert.equal(calls, 0);
});

test('login initializes CSRF and sends cookies with exact credentials and no bearer token', async () => {
    const calls = [];
    const api = createIdentityApi({ enabled: true, cookie: () => 'XSRF-TOKEN=synthetic%20csrf', fetchImpl: async (path, options) => {
        calls.push({ path, options });
        return path === '/sanctum/csrf-cookie' ? new Response(null, { status: 204 }) : json({ data: { user: { id: 7 }, context: null } });
    } });
    await api.login('Artist@example.test', ' synthetic password ');
    assert.deepEqual(calls.map(call => call.path), ['/sanctum/csrf-cookie', '/api/v1/auth/session']);
    assert.equal(calls[1].options.credentials, 'same-origin');
    assert.equal(calls[1].options.headers['X-XSRF-TOKEN'], 'synthetic csrf');
    assert.equal(calls[1].options.headers.Authorization, undefined);
    assert.deepEqual(JSON.parse(calls[1].options.body), { email: 'Artist@example.test', password: ' synthetic password ' });
});

test('API validation errors are available to the form', async () => {
    const api = createIdentityApi({ enabled: true, cookie: () => 'XSRF-TOKEN=synthetic', fetchImpl: async path => path === '/sanctum/csrf-cookie' ? new Response(null, { status: 204 }) : json({ message: 'Invalid details.', errors: { email: ['Use a valid email.'] } }, 422) });
    await assert.rejects(api.register({}), error => error instanceof IdentityApiError && error.status === 422 && error.message === 'Use a valid email.' && error.fields.email[0] === 'Use a valid email.');
});

test('server failures cannot expose diagnostics through messages or field errors', async () => {
    const api = createIdentityApi({ enabled: true, fetchImpl: async () => json({ message: 'Synthetic internal detail', errors: { name: ['Synthetic private detail'] } }, 500) });
    await assert.rejects(api.me(), error => error.status === 500 && !error.message.includes('Synthetic') && !Object.keys(error.fields).length);
});

test('expired CSRF never silently retries a mutation', async () => {
    let writes = 0;
    const api = createIdentityApi({ enabled: true, cookie: () => 'XSRF-TOKEN=synthetic', fetchImpl: async path => { if (path === '/sanctum/csrf-cookie') return new Response(null, { status: 204 }); writes++; return json({ message: 'Session expired.' }, 419); } });
    await assert.rejects(api.selectAgency('synthetic-agency'), error => error.status === 419);
    assert.equal(writes, 1);
});

test('a missing CSRF cookie prevents credential submission', async () => {
    let writes = 0;
    const api = createIdentityApi({ enabled: true, cookie: () => '', fetchImpl: async () => { writes++; return new Response(null, { status: 204 }); } });
    await assert.rejects(api.login('owner@example.test', 'synthetic'), error => error.status === 419);
    assert.equal(writes, 1);
});

test('network failures produce a safe retryable error', async () => {
    const api = createIdentityApi({ enabled: true, fetchImpl: async () => { throw new Error('Synthetic transport detail.'); } });
    await assert.rejects(api.me(), error => error.status === 0 && !error.message.includes('Synthetic transport detail'));
});
