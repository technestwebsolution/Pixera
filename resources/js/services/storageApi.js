import { formFeedback } from './formFeedback.js';

export class StorageApiError extends Error {
    constructor(status, message, code = '') {
        super(message);
        this.status = status;
        this.code = code;
    }
}

export function createStorageApi({
    fetchImpl = (...args) => fetch(...args),
    cookie = () => document.cookie,
    agencyId = () => null,
    tenantGeneration = () => null,
    enabled = true,
    faceIndexingEnabled = enabled,
    faceStatusEnabled = faceIndexingEnabled,
} = {}) {
    const captureContext = () => Object.freeze({ agencyId: agencyId(), tenantGeneration: tenantGeneration() });

    function assertContext(context, signal) {
        signal?.throwIfAborted();
        if (agencyId() !== context.agencyId || tenantGeneration() !== context.tenantGeneration) {
            throw new StorageApiError(409, 'Studio changed. Reopen this page before continuing.', 'studio_changed');
        }
    }

    function requestHeaders(context) {
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (context.agencyId) headers['X-Pixera-Agency'] = context.agencyId;
        if (context.tenantGeneration != null) headers['X-Pixera-Tenant-Generation'] = String(context.tenantGeneration);
        return headers;
    }

    async function authorizeWrite(headers, context, signal) {
        assertContext(context, signal);
        const csrf = await fetchImpl('/sanctum/csrf-cookie', { credentials: 'same-origin', headers, signal });
        assertContext(context, signal);
        if (!csrf.ok) throw new StorageApiError(csrf.status, 'Session initialization failed. Please try again.');
        const entry = cookie().split(';').map(item => item.trim()).find(item => item.startsWith('XSRF-TOKEN='));
        if (!entry) throw new StorageApiError(419, 'Session initialization failed. Refresh the page and try again.');
        headers['X-XSRF-TOKEN'] = decodeURIComponent(entry.slice('XSRF-TOKEN='.length));
    }

    function normalizeError(error, signal) {
        signal?.throwIfAborted();
        return error instanceof StorageApiError ? error : new StorageApiError(0, 'Unable to reach Pixera storage service.');
    }

    async function request(
        path,
        method = 'GET',
        body = undefined,
        {
            featureEnabled = enabled,
            disabledCode = 'integration_disabled',
            disabledMessage = 'Google Drive storage integration is disabled.',
            context = captureContext(),
            signal,
        } = {},
    ) {
        if (!featureEnabled) {
            throw new StorageApiError(503, disabledMessage, disabledCode);
        }

        const headers = requestHeaders(context);

        try {
            if (method !== 'GET') {
                await authorizeWrite(headers, context, signal);
                if (!(body instanceof FormData)) {
                    headers['Content-Type'] = 'application/json';
                }
            }

            assertContext(context, signal);
            const response = await fetchImpl(path, {
                method,
                headers,
                credentials: 'same-origin',
                signal,
                ...(body === undefined ? {} : { body: body instanceof FormData ? body : JSON.stringify(body) }),
            });

            const payload = response.status === 204 ? {} : await response.json().catch(() => ({}));
            assertContext(context, signal);
            if (!response.ok) {
                throw new StorageApiError(
                    response.status,
                    formFeedback(response.status, payload, method).message,
                    payload.code || '',
                );
            }

            return payload;
        } catch (error) {
            throw normalizeError(error, signal);
        }
    }

    async function uploadFile(galleryId, intentId, file, { onProgress, signal, context = captureContext(), galleryGeneration } = {}) {
        assertContext(context, signal);
        const path = `/api/v1/galleries/${encodeURIComponent(galleryId)}/upload-intents/${encodeURIComponent(intentId)}/file`;
        const form = new FormData();
        form.append('file', file);
        if (galleryGeneration != null) form.append('gallery_generation', String(galleryGeneration));
        if (typeof onProgress !== 'function' && !signal) return request(path, 'POST', form, { context });
        if (!enabled) throw new StorageApiError(503, 'Google Drive storage integration is disabled.', 'integration_disabled');

        const headers = requestHeaders(context);
        try {
            await authorizeWrite(headers, context, signal);
            assertContext(context, signal);
            return await new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                const abort = () => xhr.abort();
                const finish = (settle, result) => {
                    signal?.removeEventListener('abort', abort);
                    settle(result);
                };
                xhr.open('POST', path);
                xhr.withCredentials = true;
                Object.entries(headers).forEach(([key, value]) => xhr.setRequestHeader(key, value));
                xhr.upload.onprogress = event => {
                    if (event.lengthComputable) onProgress?.(event.loaded, event.total);
                };
                xhr.onload = () => {
                    try {
                        assertContext(context, signal);
                        let payload = {};
                        try { payload = xhr.responseText ? JSON.parse(xhr.responseText) : {}; } catch { /* response was not JSON */ }
                        if (xhr.status >= 200 && xhr.status < 300) finish(resolve, payload);
                        else finish(reject, new StorageApiError(xhr.status, formFeedback(xhr.status, payload, 'POST').message, payload.code || ''));
                    } catch (error) {
                        finish(reject, error);
                    }
                };
                xhr.onerror = () => finish(reject, new StorageApiError(0, 'Unable to reach Pixera storage service.'));
                xhr.onabort = () => finish(reject, new StorageApiError(0, 'Upload cancelled.', 'upload_cancelled'));
                signal?.addEventListener('abort', abort, { once: true });
                try {
                    assertContext(context, signal);
                    xhr.send(form);
                } catch (error) {
                    finish(reject, error);
                }
            });
        } catch (error) {
            throw normalizeError(error, signal);
        }
    }

    return {
        captureContext,
        assertContext,
        status: options => request('/api/v1/integrations/google-drive/status', 'GET', undefined, options),
        connect: (returnTo = '/settings/agency', options) => request('/api/v1/integrations/google-drive/connect', 'POST', { return_to: returnTo }, options),
        disconnect: options => request('/api/v1/integrations/google-drive/connection', 'DELETE', undefined, options),
        folders: (parentId = 'root', cursor = null, pageSize = 50, options) => {
            const params = new URLSearchParams({ parent_id: parentId, page_size: String(pageSize) });
            if (cursor) params.set('cursor', cursor);
            return request('/api/v1/integrations/google-drive/folders?' + params.toString(), 'GET', undefined, options);
        },
        linkFolder: (galleryId, externalFolderId, folderName, options) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-folder/link`, 'POST', {
                external_folder_id: externalFolderId,
                folder_name: folderName,
            }, options),
        createFolder: (galleryId, folderName, options) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-folder/create`, 'POST', { folder_name: folderName }, options),
        importFolder: (galleryId, linkedFolderId, cursor = null, { connectionGeneration, galleryGeneration, resume, ...options } = {}) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-folder/import`, 'POST', {
                linked_folder_id: linkedFolderId,
                ...(cursor ? { cursor } : {}),
                ...(resume && !cursor ? { resume: true } : {}),
                ...(connectionGeneration == null ? {} : { connection_generation: connectionGeneration }),
                ...(galleryGeneration == null ? {} : { gallery_generation: galleryGeneration }),
            }, options),
        createUploadIntent: (galleryId, metadata, options) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/upload-intents`, 'POST', metadata, options),
        uploadFile,
        syncStatus: (galleryId, { verifyUpload = false, ...options } = {}) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-sync/status${verifyUpload ? '?verify_upload=1' : ''}`, 'GET', undefined, options),
        agencySyncStatus: () =>
            request('/api/v1/integrations/google-drive/sync-status'),
        triggerSync: (galleryId, forceFullInventory = false, options) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-sync/run`, 'POST', {
                force_full_inventory: forceFullInventory,
            }, options),
        faceIndexingStatus: galleryId =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/face-indexing/status`, 'GET', undefined, {
                featureEnabled: faceStatusEnabled,
                disabledCode: 'face_recognition_disabled',
                disabledMessage: 'Face recognition indexing is currently disabled.',
            }),
        requestFaceIndexing: galleryId =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/face-indexing/request`, 'POST', undefined, {
                featureEnabled: faceIndexingEnabled,
                disabledCode: 'face_recognition_disabled',
                disabledMessage: 'Face recognition indexing is currently disabled.',
            }),
        pauseFaceIndexing: galleryId =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/face-indexing/pause`, 'POST', undefined, {
                featureEnabled: faceIndexingEnabled,
                disabledCode: 'face_recognition_disabled',
                disabledMessage: 'Face recognition indexing is currently disabled.',
            }),
        resumeFaceIndexing: galleryId =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/face-indexing/resume`, 'POST', undefined, {
                featureEnabled: faceIndexingEnabled,
                disabledCode: 'face_recognition_disabled',
                disabledMessage: 'Face recognition indexing is currently disabled.',
            }),
        retryFailedFaceIndexing: galleryId =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/face-indexing/retry-failed`, 'POST', undefined, {
                featureEnabled: faceIndexingEnabled,
                disabledCode: 'face_recognition_disabled',
                disabledMessage: 'Face recognition indexing is currently disabled.',
            }),
    };
}
