import test from 'node:test';
import assert from 'node:assert/strict';
import {createGalleryApi, GalleryApiError} from '../../resources/js/services/galleryApi.js';

test('local gallery multipart upload carries the captured agency, generation and CSRF without forcing a content type', async () => {
    const calls = [];
    const api = createGalleryApi({enabled: true, agencyId: () => 'synthetic-a', tenantGeneration: () => 5,
        cookie: () => 'XSRF-TOKEN=synthetic', fetchImpl: async (path, options) => {
            calls.push({path, options});
            return new Response(JSON.stringify({data: {id: 'synthetic-asset'}}));
        }});
    const form = new FormData();
    form.append('request_key', 'synthetic-stable-key');
    await api.uploadLocal('synthetic-gallery', form, {agencyId: 'synthetic-a'});
    assert.equal(calls[1].path, '/api/v1/galleries/synthetic-gallery/local-uploads');
    assert.equal(calls[1].options.body, form);
    assert.equal(calls[1].options.headers['X-Pixera-Agency'], 'synthetic-a');
    assert.equal(calls[1].options.headers['X-Pixera-Tenant-Generation'], '5');
    assert.equal(calls[1].options.headers['X-XSRF-TOKEN'], 'synthetic');
    assert.equal(calls[1].options.headers['Content-Type'], undefined);
});

test('local gallery uploads reject a changed agency before sending bytes and during CSRF initialization', async () => {
    let agency = 'synthetic-a';
    const calls = [];
    const api = createGalleryApi({enabled: true, agencyId: () => agency, cookie: () => 'XSRF-TOKEN=synthetic',
        fetchImpl: async path => {calls.push(path); agency = 'synthetic-b'; return new Response(null, {status: 204});}});
    await assert.rejects(api.uploadLocal('gallery', new FormData(), {agencyId: 'synthetic-previous'}), error => error instanceof GalleryApiError && error.status === 409);
    assert.equal(calls.length, 0);
    await assert.rejects(api.uploadLocal('gallery', new FormData(), {agencyId: 'synthetic-a'}), error => error.status === 409);
    assert.deepEqual(calls, ['/sanctum/csrf-cookie']);
});

test('Drive and face-indexing actions carry a captured tenant generation and reject agency changes during CSRF', async () => {
    const {createStorageApi} = await import('../../resources/js/services/storageApi.js');
    let agency = 'synthetic-a';
    let changeDuringCsrf = false;
    const calls = [];
    const api = createStorageApi({agencyId: () => agency, tenantGeneration: () => 2, cookie: () => 'XSRF-TOKEN=synthetic',
        fetchImpl: async (path, options) => {
            calls.push({path, options});
            if (changeDuringCsrf) agency = 'synthetic-b';
            return new Response(JSON.stringify({data: {}}));
        }});
    await api.requestFaceIndexing('synthetic-gallery');
    assert.equal(calls[1].options.headers['X-Pixera-Tenant-Generation'], '2');
    assert.equal(calls[1].options.headers['X-Pixera-Agency'], 'synthetic-a');
    changeDuringCsrf = true;
    await assert.rejects(api.connect(), failure => failure.status === 409);
    assert.equal(calls.length, 3);
});
