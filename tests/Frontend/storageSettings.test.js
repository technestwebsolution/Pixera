import test from 'node:test';
import assert from 'node:assert/strict';
import { createStorageApi, StorageApiError } from '../../resources/js/services/storageApi.js';

test('disabled storage integration makes zero network requests and fails closed', async () => {
    let called = false;
    const api = createStorageApi({
        enabled: false,
        fetchImpl: async () => {
            called = true;
            return new Response('{}', { status: 200 });
        },
    });

    await assert.rejects(() => api.status(), err => err instanceof StorageApiError && err.status === 503);
    assert.equal(called, false);
});

test('storage API sends XSRF cookie header and X-Pixera-Agency on Drive mutations without storing tokens', async () => {
    const requests = [];
    const api = createStorageApi({
        enabled: true,
        agencyId: () => 'agency-uuid-123',
        cookie: () => 'XSRF-TOKEN=synthetic%20csrf',
        fetchImpl: async (url, options = {}) => {
            requests.push({ url, options });
            if (url === '/sanctum/csrf-cookie') {
                return new Response(null, { status: 204 });
            }
            return new Response(JSON.stringify({ data: { authorization_url: 'https://accounts.google.com/o/oauth2/v2/auth?state=x' } }), { status: 201 });
        },
    });

    const result = await api.connect('/settings/agency');
    assert.equal(result.data.authorization_url.startsWith('https://accounts.google.com/'), true);
    assert.equal(requests.length, 2);
    assert.equal(requests[1].options.method, 'POST');
    assert.equal(requests[1].options.headers['X-XSRF-TOKEN'], 'synthetic csrf');
    assert.equal(requests[1].options.headers['X-Pixera-Agency'], 'agency-uuid-123');
});

test('folder browsing encodes query parameters cleanly and surfaces sanitized quota/auth errors', async () => {
    let requestedUrl = '';
    const api = createStorageApi({
        enabled: true,
        agencyId: () => 'agency-uuid-123',
        fetchImpl: async (url) => {
            requestedUrl = url;
            return new Response(JSON.stringify({ message: 'Google Drive rate limit reached.', code: 'drive_rate_limited' }), { status: 429 });
        },
    });

    await assert.rejects(
        () => api.folders('folder&inject=1', 'cur=2'),
        err => err instanceof StorageApiError && err.status === 429 && err.code === 'drive_rate_limited',
    );
    assert.equal(requestedUrl.includes('parent_id=folder%26inject%3D1'), true);
    assert.equal(requestedUrl.includes('cursor=cur%3D2'), true);
});

test('sync status and manual sync trigger bind agency context and CSRF without client tokens', async () => {
    const calls = [];
    const api = createStorageApi({
        enabled: true,
        agencyId: () => 'agency-sync-1',
        cookie: () => 'XSRF-TOKEN=synthetic-sync-xsrf',
        fetchImpl: async (url, options = {}) => {
            calls.push({ url, options });
            if (url === '/sanctum/csrf-cookie') {
                return new Response(null, { status: 204 });
            }
            if (url.endsWith('/integrations/google-drive/sync-status')) {
                return new Response(JSON.stringify({
                    data: {
                        integration_enabled: true,
                        sync_enabled: true,
                        sync_running: false,
                        reconnection_required: false,
                        face_indexing: { active: false, prepared_intents: 2 },
                    },
                }), { status: 200 });
            }
            if (url.endsWith('/drive-sync/status')) {
                return new Response(JSON.stringify({
                    data: {
                        integration_enabled: true,
                        sync_enabled: true,
                        sync_running: false,
                        counts: { discovered: 5, registered: 5, updated: 1, unavailable: 0, failed: 0 },
                        thumbnails: { total_assets: 5, ready: 5, pending: 0, failed: 0 },
                        face_indexing: { active: false, prepared_intents: 5 },
                    },
                }), { status: 200 });
            }
            return new Response(JSON.stringify({ data: { queued: true, mode: 'incremental_changes' } }), { status: 202 });
        },
    });

    const status = await api.syncStatus('gal-1');
    assert.equal(status.data.face_indexing.active, false);
    assert.equal(status.data.thumbnails.ready, 5);

    const trigger = await api.triggerSync('gal-1', true);
    assert.equal(trigger.data.queued, true);
    assert.equal(calls.length, 3);
    assert.equal(calls[2].options.method, 'POST');
    assert.equal(calls[2].options.headers['X-XSRF-TOKEN'], 'synthetic-sync-xsrf');
    assert.equal(calls[2].options.headers['X-Pixera-Agency'], 'agency-sync-1');
    assert.equal(calls[2].options.body, JSON.stringify({ force_full_inventory: true }));

    const agencyStatus = await api.agencySyncStatus();
    assert.equal(agencyStatus.data.face_indexing.active, false);
    assert.equal(calls[3].url, '/api/v1/integrations/google-drive/sync-status');
});

test('disabled face indexing fails closed without network requests even when storage is enabled', async () => {
    let called = false;
    const api = createStorageApi({
        enabled: true,
        faceIndexingEnabled: false,
        fetchImpl: async () => {
            called = true;
            return new Response('{}', { status: 200 });
        },
    });

    await assert.rejects(
        () => api.faceIndexingStatus('gal-1'),
        err => err instanceof StorageApiError && err.status === 503 && err.code === 'face_recognition_disabled',
    );
    await assert.rejects(
        () => api.requestFaceIndexing('gal-1'),
        err => err instanceof StorageApiError && err.status === 503 && err.code === 'face_recognition_disabled',
    );
    assert.equal(called, false);
});

test('face indexing API reads metrics and sends CSRF and agency headers on request, pause, resume and retry', async () => {
    const calls = [];
    const api = createStorageApi({
        enabled: true,
        faceIndexingEnabled: true,
        agencyId: () => 'agency-face-1',
        cookie: () => 'XSRF-TOKEN=synthetic-face-xsrf',
        fetchImpl: async (url, options = {}) => {
            calls.push({ url, options });
            if (url === '/sanctum/csrf-cookie') {
                return new Response(null, { status: 204 });
            }
            if (url.endsWith('/face-indexing/status')) {
                return new Response(JSON.stringify({
                    data: {
                        integration_enabled: true,
                        gallery_indexing_ready: false,
                        indexing_paused: false,
                        counts: {
                            total_eligible: 12,
                            pending: 2,
                            processing: 1,
                            indexed: 7,
                            no_faces: 1,
                            rejected_quality: 0,
                            failed: 1,
                            reconciliation_required: 0,
                            excluded: 0,
                        },
                        usage: {
                            estimated_credits: 744,
                            estimated_micro_usd: 7440,
                            monthly_index_used: 8,
                            monthly_index_limit: 500,
                        },
                    },
                }), { status: 200 });
            }
            return new Response(JSON.stringify({ data: { queued: 2, retried: 1, reconciliation_skipped: 0 } }), { status: 202 });
        },
    });

    const status = await api.faceIndexingStatus('gal/1');
    assert.equal(status.data.counts.indexed, 7);
    assert.equal(status.data.usage.estimated_credits, 744);
    assert.equal(calls[0].url, '/api/v1/galleries/gal%2F1/face-indexing/status');

    await api.requestFaceIndexing('gal/1');
    await api.pauseFaceIndexing('gal/1');
    await api.resumeFaceIndexing('gal/1');
    await api.retryFailedFaceIndexing('gal/1');

    const postUrls = calls.filter(c => c.options.method === 'POST').map(c => c.url);
    assert.deepEqual(postUrls, [
        '/api/v1/galleries/gal%2F1/face-indexing/request',
        '/api/v1/galleries/gal%2F1/face-indexing/pause',
        '/api/v1/galleries/gal%2F1/face-indexing/resume',
        '/api/v1/galleries/gal%2F1/face-indexing/retry-failed',
    ]);
    for (const post of calls.filter(c => c.options.method === 'POST')) {
        assert.equal(post.options.headers['X-XSRF-TOKEN'], 'synthetic-face-xsrf');
        assert.equal(post.options.headers['X-Pixera-Agency'], 'agency-face-1');
    }
});

test('read-only gallery counts never activate a disabled indexing operation', async () => {
    const calls = [];
    const api = createStorageApi({
        enabled: true, faceIndexingEnabled: false, faceStatusEnabled: true,
        agencyId: () => 'agency',
        fetchImpl: async url => {
            calls.push(url);
            return new Response(JSON.stringify({ data: { counts: { total_eligible: 7, indexed: 0 } } }));
        },
    });
    assert.equal((await api.faceIndexingStatus('gallery')).data.counts.total_eligible, 7);
    await assert.rejects(() => api.requestFaceIndexing('gallery'), err => err.status === 503);
    assert.deepEqual(calls, ['/api/v1/galleries/gallery/face-indexing/status']);
});
