import assert from 'node:assert/strict';
import test from 'node:test';
import { createRenderer, defineComponent, ref } from 'vue';
import { continueDriveImport, newDriveImport } from '../../resources/js/features/galleries/driveImport.js';
import { useDriveUploads } from '../../resources/js/features/galleries/useDriveUploads.js';
import { createStorageApi } from '../../resources/js/services/storageApi.js';

const turn = () => new Promise(resolve => setImmediate(resolve));
function deferred() {
    return Promise.withResolvers();
}
async function until(condition) {
    for (let step = 0; step < 50; step++) {
        if (condition()) return;
        await new Promise(resolve => setTimeout(resolve, 5));
    }
    assert.fail('Asynchronous queue state did not settle');
}

test('import retains the failed continuation and adds counts after a successful retry', async () => {
    const state = newDriveImport();
    const cursors = [];
    let interrupted = true;
    const pages = new Map([
        [null, { imported: 100, nextCursor: 'page2' }],
        ['page2', { imported: 100, existing: 2, nextCursor: 'page3' }],
        ['page3', { imported: 51, updated: 3, unsupported: 4, failed: 1, nextCursor: null }],
    ]);
    const fetchPage = async cursor => {
        cursors.push(cursor);
        if (cursor === 'page2' && interrupted) throw new Error('Network unavailable');
        return { data: pages.get(cursor) };
    };
    await assert.rejects(continueDriveImport(state, fetchPage), /Network unavailable/);
    assert.equal(state.cursor, 'page2');
    assert.equal(state.complete, false);
    interrupted = false;
    assert.equal(await continueDriveImport(state, fetchPage, { maxPages: 1 }), false);
    assert.equal(await continueDriveImport(state, fetchPage), true);
    assert.deepEqual(state.counts, { imported: 251, existing: 2, updated: 3, unsupported: 4, failed: 1 });
    assert.deepEqual(cursors, [null, 'page2', 'page2', 'page3']);
});

test('import stops repeated cursors without reporting completion', async () => {
    const state = newDriveImport();
    const fetchPage = async () => ({ data: { imported: 1, nextCursor: 'repeated' } });
    await assert.rejects(continueDriveImport(state, fetchPage), /repeated an import page/);
    assert.equal(state.pages, 2);
    assert.equal(state.complete, false);
    assert.equal(state.invalidCursor, true);
});

test('aborted and stale multipart uploads send zero bytes before or during CSRF', async () => {
    const csrf = deferred();
    const calls = [];
    let generation = 1;
    const api = createStorageApi({
        agencyId: () => 'studio-one', tenantGeneration: () => generation,
        fetchImpl: (path, options) => { calls.push([path, options]); return csrf.promise; },
        cookie: () => 'XSRF-TOKEN=synthetic',
    });
    const file = new File(['jpeg'], 'sample.jpg', { type: 'image/jpeg' });
    const alreadyAborted = new AbortController();
    alreadyAborted.abort();
    await assert.rejects(api.uploadFile('gallery-one', 'intent-one', file, { signal: alreadyAborted.signal }), { name: 'AbortError' });
    assert.equal(calls.length, 0);

    const active = new AbortController();
    const cancelled = api.uploadFile('gallery-one', 'intent-one', file, { signal: active.signal });
    const stale = api.uploadFile('gallery-one', 'intent-two', file, { onProgress() {} });
    active.abort();
    generation++;
    csrf.resolve(new Response(null, { status: 204 }));
    await assert.rejects(cancelled, { name: 'AbortError' });
    await assert.rejects(stale, { code: 'studio_changed' });
    assert.deepEqual(calls.map(([path]) => path), ['/sanctum/csrf-cookie', '/sanctum/csrf-cookie']);
    assert.equal(calls[0][1].signal, active.signal);
});

function mountQueue({ api, context, preview = async () => URL.createObjectURL(new Blob()), onRegistered = () => {} }) {
    const renderer = createRenderer({
        createComment: () => ({}), insert() {}, remove() {},
    });
    let destination = Object.freeze({ api, context, key: 'studio|gallery-one|folder', galleryId: 'gallery-one', folderId: 'folder-one',
        connectionGeneration: 3, galleryGeneration: 5 });
    let queue;
    const app = renderer.createApp(defineComponent({
        setup() {
            queue = useDriveUploads({
                currentDestination: () => destination,
                limits: ref({ mime_types: ['image/jpeg'], max_bytes: 1024 }),
                galleryApi: () => ({ fetchThumbnailBlobUrl: preview }),
                onRegistered,
            });
            return () => null;
        },
    }));
    app.mount({});
    return { app, queue, changeGallery: () => { destination = { ...destination, key: 'studio|gallery-two|folder', galleryId: 'gallery-two' }; } };
}

const sample = name => new File(['fake-jpeg'], name, { type: 'image/jpeg' });

test('queue caps active uploads, cancels waiting items and retries an ambiguous transfer with the same intent key', async () => {
    const transfers = [];
    const intentCalls = [];
    const context = { agencyId: 'agency', tenantGeneration: 3 };
    const thumbnail = deferred();
    let refreshed = 0;
    const { app, queue } = mountQueue({
        context, preview: () => thumbnail.promise, onRegistered: () => refreshed++,
        api: {
            assertContext(captured) { assert.equal(captured, context); },
            async createUploadIntent(gallery, metadata) {
                intentCalls.push({ gallery, metadata });
                return { data: { upload_intent_id: metadata.idempotency_key } };
            },
            uploadFile(gallery, intent, file, { signal }) {
                const transfer = deferred();
                transfers.push({ ...transfer, gallery, intent, name: file.name });
                signal.addEventListener('abort', () => transfer.reject(signal.reason), { once: true });
                return transfer.promise;
            },
        },
    });
    queue.addFiles([sample('a.jpg'), sample('b.jpg'), sample('c.jpg')]);
    const [first, second, third] = queue.entries.value;
    assert.equal(third.status, 'waiting');
    queue.cancel(third);
    await until(() => transfers.length === 2);
    queue.cancel(first);
    await until(() => first.status === 'cancelled');
    queue.retry(first);
    await until(() => transfers.length === 3);
    assert.equal(transfers[0].intent, transfers[2].intent);
    assert.deepEqual(intentCalls.map(call => [call.gallery, call.metadata.linked_folder_id, call.metadata.gallery_generation]),
        Array(3).fill(['gallery-one', 'folder-one', 5]));
    transfers[2].resolve({ data: { asset_id: 'photo', current_version: 1 } });
    await until(() => first.status === 'processing');
    assert.equal(refreshed, 1);
    assert.equal(queue.completed.value, 0);
    thumbnail.resolve(URL.createObjectURL(new Blob()));
    await until(() => first.status === 'ready');
    app.unmount();
    await turn();
    assert.equal(second.status, 'cancelled');
    assert.equal(third.status, 'cancelled');
    assert.equal(queue.entries.value.length, 0);
});

test('queue validates before reading and discards work selected for a different gallery while files are read', async () => {
    const bytes = deferred();
    const oldPhoto = sample('slow.jpg');
    oldPhoto.arrayBuffer = () => bytes.promise;
    const invalidPhoto = new File(['data'], 'test.pdf', { type: 'application/pdf' });
    invalidPhoto.arrayBuffer = () => assert.fail('An invalid photo was read');
    const { app, queue, changeGallery } = mountQueue({
        context: {},
        api: { assertContext() {}, createUploadIntent() { assert.fail('A stale upload created an intent'); } },
    });
    queue.addFiles([oldPhoto, invalidPhoto]);
    const [slow, invalid] = queue.entries.value;
    assert.equal(invalid.status, 'failed');
    changeGallery();
    bytes.resolve(new ArrayBuffer(4));
    await until(() => slow.status === 'cancelled');
    app.unmount();
});
