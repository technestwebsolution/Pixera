import test from 'node:test';
import assert from 'node:assert/strict';
import {
    createGuestGalleryApi,
    GuestGalleryApiError,
    takeShareCredentialFragment,
} from '../../resources/js/services/guestGalleryApi.js';
import {
    CANCELLED_SEARCH_NOTICE,
    createSearchSessionTracker,
    formatSearchingLabel,
    resolveSearchFailureState,
} from '../../resources/js/features/guestGallery/searchStatus.js';

test('disabled recognition rejects biometric calls without network traffic while allowing Full Gallery requests when storage enabled', async () => {
    const urls = [];
    const api = createGuestGalleryApi({
        enabled: true,
        recognitionEnabled: false,
        fetchImpl: async url => {
            urls.push(url);
            return new Response(JSON.stringify({ data: [], meta: { page: 1, per_page: 20, total: 0, has_more: false } }), { status: 200 });
        },
    });

    await api.getFullGallery('gal-1', 'ag-1', 'synthetic-cap', 1, 20);
    assert.equal(urls.length, 1);

    await assert.rejects(
        () => api.grantConsent('gal-1', 'ag-1', 'synthetic-cap'),
        err => err instanceof GuestGalleryApiError && err.status === 503 && err.code === 'face_recognition_disabled',
    );
    await assert.rejects(
        () => api.submitSelfieSearch('gal-1', 'ag-1', 'synthetic-cap', new Blob(['x']), 'idem-1'),
        err => err instanceof GuestGalleryApiError && err.status === 503 && err.code === 'face_recognition_disabled',
    );
    assert.equal(urls.length, 1);
});

test('guest selfie search sends capability header, CSRF cookie and multipart selfie without query tokens', async () => {
    const requests = [];
    const api = createGuestGalleryApi({
        enabled: true,
        recognitionEnabled: true,
        cookie: () => 'XSRF-TOKEN=synthetic-guest-xsrf',
        fetchImpl: async (url, options = {}) => {
            requests.push({ url, options });
            if (url === '/sanctum/csrf-cookie') {
                return new Response(null, { status: 204 });
            }
            if (url.includes('/selfie-searches/sess-1?')) {
                return new Response(JSON.stringify({
                    data: [{ asset_id: 'asset-21', asset_version: 1, similarity_score: 0.91 }],
                    meta: { page: 2, per_page: 20, total: 21, has_more: false },
                }), { status: 200 });
            }
            return new Response(JSON.stringify({
                data: [{ asset_id: 'asset-1', asset_version: 1, download_allowed: true, watermark_required: false }],
                meta: { search_session_id: 'sess-1', status: 'succeeded', page: 1, per_page: 20, total: 21, has_more: true },
            }), { status: 200 });
        },
    });

    const page1 = await api.submitSelfieSearch('gal-1', 'ag-1', 'synthetic-guest-cap', new Blob(['img'], { type: 'image/jpeg' }), 'idem-selfie-1');
    assert.equal(page1.meta.search_session_id, 'sess-1');
    assert.equal(requests[1].options.method, 'POST');
    assert.equal(requests[1].options.headers['X-Pixera-Gallery-Token'], 'synthetic-guest-cap');
    assert.equal(requests[1].options.headers['X-XSRF-TOKEN'], 'synthetic-guest-xsrf');
    assert.equal(requests[1].options.headers['X-Idempotency-Key'], 'idem-selfie-1');
    assert.equal(requests[1].options.body instanceof FormData, true);
    assert.equal(requests[1].url.includes('synthetic-guest-cap'), false);

    const page2 = await api.getSearchPage('gal-1', 'sess-1', 'ag-1', 'synthetic-guest-cap', 2, 20);
    assert.equal(page2.meta.page, 2);
    assert.equal(requests[2].options.method, 'GET');
    assert.equal(requests[2].options.headers['X-Pixera-Gallery-Token'], 'synthetic-guest-cap');

    const thumbUrl = api.buildThumbnailUrl('gal-1', 'asset-1', 'ag-1', 1, 'personalized_selfie', 'thumb_md', 'sess-1');
    assert.equal(thumbUrl.includes('synthetic-guest-cap'), false);
    assert.equal(thumbUrl.includes('mode=personalized_selfie'), true);
    assert.equal(thumbUrl.includes('search_session_id=sess-1'), true);

    const mediaUrl = api.buildMediaUrl('gal-1', 'asset-1', 'ag-1', 1, 'personalized_selfie', 'sess-1');
    assert.equal(mediaUrl.includes('mode=personalized_selfie'), true);
    assert.equal(mediaUrl.includes('search_session_id=sess-1'), true);
});

test('guestGalleryApi surfaces 202 in-progress, 409 idempotency conflict, 503 reconciliation and aborts cleanly', async () => {
    const api = createGuestGalleryApi({
        enabled: true,
        recognitionEnabled: true,
        cookie: () => 'XSRF-TOKEN=synthetic-guest-xsrf',
        fetchImpl: async (url, options = {}) => {
            if (options.signal?.aborted) {
                throw new DOMException('Aborted', 'AbortError');
            }
            if (url === '/sanctum/csrf-cookie') {
                return new Response(null, { status: 204 });
            }
            if (options.headers?.['X-Idempotency-Key'] === 'inflight-key') {
                return new Response(JSON.stringify({
                    message: 'Search in progress',
                    code: 'search_in_progress',
                    meta: { search_session_id: 'sess-run-1', status: 'running' },
                }), { status: 202 });
            }
            if (options.headers?.['X-Idempotency-Key'] === 'conflict-key') {
                return new Response(JSON.stringify({
                    message: 'Different selfie',
                    code: 'selfie_idempotency_conflict',
                }), { status: 409 });
            }
            return new Response(JSON.stringify({
                message: 'Reconciling',
                code: 'search_reconciliation_required',
            }), { status: 503 });
        },
    });

    const inFlight = await api.submitSelfieSearch('gal-1', 'ag-1', 'synthetic-cap', new Blob(['x']), 'inflight-key');
    assert.equal(inFlight.httpStatus, 202);
    assert.equal(inFlight.code, 'search_in_progress');
    assert.equal(inFlight.meta.search_session_id, 'sess-run-1');

    await assert.rejects(
        () => api.submitSelfieSearch('gal-1', 'ag-1', 'synthetic-cap', new Blob(['y']), 'conflict-key'),
        err => err instanceof GuestGalleryApiError && err.status === 409 && err.code === 'selfie_idempotency_conflict',
    );

    await assert.rejects(
        () => api.submitSelfieSearch('gal-1', 'ag-1', 'synthetic-cap', new Blob(['z']), 'reconcile-key'),
        err => err instanceof GuestGalleryApiError && err.status === 503 && err.code === 'search_reconciliation_required',
    );

    const controller = new AbortController();
    controller.abort();
    await assert.rejects(
        () => api.getSearchPage('gal-1', 'sess-1', 'ag-1', 'synthetic-cap', 1, 20, { signal: controller.signal }),
        err => err instanceof GuestGalleryApiError && err.code === 'aborted',
    );
});

test('slow search UX helpers show honest elapsed seconds and preserve idempotency key on transient failures', async () => {
    assert.equal(formatSearchingLabel(0), 'Searching event photographs…');
    assert.equal(formatSearchingLabel(6), 'Searching event photographs (6s elapsed)…');
    assert.equal(formatSearchingLabel(6).includes('%'), false);

    assert.equal(resolveSearchFailureState({ code: 'recognition_busy' }).clearIdempotencyKey, false);
    assert.equal(resolveSearchFailureState({ code: 'search_reconciliation_required' }).clearIdempotencyKey, false);
    assert.equal(resolveSearchFailureState({ code: 'selfie_idempotency_conflict' }).clearIdempotencyKey, true);

    const keysSeen = [];
    const api = createGuestGalleryApi({
        enabled: true,
        recognitionEnabled: true,
        cookie: () => 'XSRF-TOKEN=synthetic-guest-xsrf',
        fetchImpl: async (url, options = {}) => {
            if (url === '/sanctum/csrf-cookie') {
                return new Response(null, { status: 204 });
            }
            keysSeen.push(options.headers?.['X-Idempotency-Key']);
            if (options.signal?.aborted) {
                throw new DOMException('Aborted', 'AbortError');
            }
            return new Response(JSON.stringify({ data: [], meta: { search_session_id: 'sess-retry', status: 'no_match' } }), { status: 200 });
        },
    });

    const controller = new AbortController();
    controller.abort();
    await assert.rejects(
        () => api.submitSelfieSearch('gal-1', 'ag-1', 'synthetic-cap', new Blob(['x']), 'idem-keep', { signal: controller.signal }),
        err => err instanceof GuestGalleryApiError && err.code === 'aborted',
    );

    const retried = await api.submitSelfieSearch('gal-1', 'ag-1', 'synthetic-cap', new Blob(['x']), 'idem-keep');
    assert.equal(retried.meta.search_session_id, 'sess-retry');
    assert.deepEqual(keysSeen, ['idem-keep', 'idem-keep']);
});

test('search session tracker prevents cancelled stale requests from stopping a newer search timer or clobbering active state', async () => {
    const intervals = new Map();
    let nextTimerId = 1;
    const setIntervalMock = (fn, ms) => {
        const id = nextTimerId++;
        intervals.set(id, { fn, ms });
        return id;
    };
    const clearIntervalMock = id => {
        intervals.delete(id);
    };

    const tracker = createSearchSessionTracker({
        setIntervalFn: setIntervalMock,
        clearIntervalFn: clearIntervalMock,
    });

    const elapsedTicks1 = [];
    const handle1 = tracker.begin(sec => elapsedTicks1.push(sec));
    assert.equal(intervals.size, 1);
    assert.equal(tracker.isCurrent(handle1), true);
    assert.equal(handle1.controller.signal.aborted, false);

    // Cancel request #1 while still unresolved: must abort #1, stop its timer, bump epoch, and state honest server warning.
    const cancelNotice = tracker.cancel();
    assert.equal(cancelNotice, CANCELLED_SEARCH_NOTICE);
    assert.equal(cancelNotice.includes('refund'), false);
    assert.equal(cancelNotice.includes('checks that search instead of billing a duplicate'), true);
    assert.equal(handle1.controller.signal.aborted, true);
    assert.equal(tracker.isCurrent(handle1), false);
    assert.equal(intervals.size, 0);

    // Start retry request #2 immediately using same selfie/idempotencyKey while stale request #1 settles late.
    const elapsedTicks2 = [];
    const handle2 = tracker.begin(sec => elapsedTicks2.push(sec));
    assert.equal(intervals.size, 1);
    assert.equal(tracker.isCurrent(handle2), true);
    assert.equal(handle2.controller.signal.aborted, false);

    // Late settlement of stale request #1 must NOT clear request #2's timer or run onFinish callback.
    let staleFinishCalled = false;
    const staleAccepted = tracker.finish(handle1, () => {
        staleFinishCalled = true;
    });
    assert.equal(staleAccepted, false);
    assert.equal(staleFinishCalled, false);
    assert.equal(intervals.size, 1);
    assert.equal(tracker.isCurrent(handle2), true);
    assert.equal(handle2.controller.signal.aborted, false);

    // Fire active timer tick for request #2 cleanly.
    const activeTimerEntry = [...intervals.values()][0];
    activeTimerEntry.fn();
    assert.deepEqual(elapsedTicks2, [1]);

    // Completing active request #2 clears its timer cleanly.
    let activeFinishCalled = false;
    const activeAccepted = tracker.finish(handle2, () => {
        activeFinishCalled = true;
    });
    assert.equal(activeAccepted, true);
    assert.equal(activeFinishCalled, true);
    assert.equal(intervals.size, 0);
});

test('takeShareCredentialFragment extracts fragment secret and immediately strips it from browser URL', () => {
    const replaced = [];
    const loc = {
        pathname: '/g/sh_syntheticref1234',
        search: '?utm=qr',
        hash: '#c=px_g_syntheticsecret123&view=full',
    };
    const hist = {
        replaceState: (_state, _title, nextUrl) => replaced.push(nextUrl),
    };

    const cred = takeShareCredentialFragment(loc, hist);
    assert.equal(cred, 'px_g_syntheticsecret123');
    assert.equal(replaced.length, 1);
    assert.equal(replaced[0], '/g/sh_syntheticref1234?utm=qr#view=full');

    const emptyCred = takeShareCredentialFragment({ pathname: '/g/sh_none', search: '', hash: '' }, hist);
    assert.equal(emptyCred, '');
});

test('share-link transport redeems fragment secret via header and restores cookie session without URL secrets', async () => {
    const calls = [];
    const api = createGuestGalleryApi({
        enabled: true,
        recognitionEnabled: true,
        cookie: () => 'XSRF-TOKEN=synthetic-xsrf',
        fetchImpl: async (url, options = {}) => {
            calls.push({ url, options });
            if (url === '/sanctum/csrf-cookie') {
                return new Response(null, { status: 204 });
            }
            return new Response(JSON.stringify({ data: { gallery_title: 'Winter Gala' } }), { status: 200 });
        },
    });

    await api.redeemShareSession('sh_synthetic1234', 'synthetic-cap-secret');
    assert.equal(calls[1].url, '/api/v1/guest-shares/sh_synthetic1234/session');
    assert.equal(calls[1].options.method, 'POST');
    assert.equal(calls[1].options.headers['X-Pixera-Gallery-Token'], 'synthetic-cap-secret');
    assert.equal(calls[1].url.includes('synthetic-cap-secret'), false);

    await api.getShareSession('sh_synthetic1234');
    assert.equal(calls[2].url, '/api/v1/guest-shares/sh_synthetic1234/session');
    assert.equal(calls[2].options.method, 'GET');
    assert.equal(calls[2].options.headers['X-Pixera-Gallery-Token'], undefined);

    const thumb = api.buildShareThumbnailUrl('sh_synthetic1234', 'asset-1', 2, 'full', 'thumb_md');
    assert.equal(thumb, '/api/v1/guest-shares/sh_synthetic1234/assets/asset-1/thumbnail?version=2&mode=full&variant=thumb_md');
    const media = api.buildShareMediaUrl('sh_synthetic1234', 'asset-1', 2, 'full', '', true);
    assert.equal(media.includes('download=1'), true);
});

test('erasure requests and status stay session scoped with recognition disabled', async () => {
    const calls = [];
    const api = createGuestGalleryApi({
        enabled: true,
        recognitionEnabled: false,
        cookie: () => 'XSRF-TOKEN=synthetic',
        fetchImpl: async (url, options) => {
            if (url === '/sanctum/csrf-cookie') return new Response(null, { status: 204 });
            calls.push([url, options.method]);
            return new Response(JSON.stringify({ data: { erasure: { access_revoked: true, verified: false } } }));
        },
    });
    await api.requestShareErasure('scope/1');
    const status = await api.getShareErasureStatus('scope/1');
    assert.equal(status.data.erasure.verified, false);
    const path = '/api/v1/guest-shares/scope%2F1/biometric-erasure';
    assert.deepEqual(calls, [[path, 'POST'], [path, 'GET']]);
});
