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
} = {}) {
    async function request(
        path,
        method = 'GET',
        body = undefined,
        {
            featureEnabled = enabled,
            disabledCode = 'integration_disabled',
            disabledMessage = 'Google Drive storage integration is disabled.',
        } = {},
    ) {
        if (!featureEnabled) {
            throw new StorageApiError(503, disabledMessage, disabledCode);
        }

        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };

        const currentAgency = agencyId();
        const generation = tenantGeneration();
        if (generation != null) headers['X-Pixera-Tenant-Generation'] = String(generation);
        if (currentAgency) {
            headers['X-Pixera-Agency'] = currentAgency;
        }

        try {
            if (method !== 'GET') {
                const csrf = await fetchImpl('/sanctum/csrf-cookie', { credentials: 'same-origin', headers });
                if (!csrf.ok) {
                    throw new StorageApiError(csrf.status, 'Session initialization failed. Please try again.');
                }

                const xsrfEntry = cookie()
                    .split(';')
                    .map(item => item.trim())
                    .find(item => item.startsWith('XSRF-TOKEN='));
                if (!xsrfEntry) {
                    throw new StorageApiError(419, 'Session initialization failed. Refresh the page and try again.');
                }

                if (agencyId() !== currentAgency) throw new StorageApiError(409, 'Studio changed. Reopen this page before saving.');
                headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfEntry.slice('XSRF-TOKEN='.length));
                if (!(body instanceof FormData)) {
                    headers['Content-Type'] = 'application/json';
                }
            }

            const response = await fetchImpl(path, {
                method,
                headers,
                credentials: 'same-origin',
                ...(body === undefined ? {} : { body: body instanceof FormData ? body : JSON.stringify(body) }),
            });

            const payload = response.status === 204 ? {} : await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new StorageApiError(
                    response.status,
                    payload.message || 'Storage operation failed.',
                    payload.code || '',
                );
            }

            return payload;
        } catch (error) {
            if (error instanceof StorageApiError) {
                throw error;
            }
            throw new StorageApiError(0, 'Unable to reach Pixera storage service.');
        }
    }

    return {
        status: () => request('/api/v1/integrations/google-drive/status'),
        connect: (returnTo = '/settings/agency') => request('/api/v1/integrations/google-drive/connect', 'POST', { return_to: returnTo }),
        disconnect: () => request('/api/v1/integrations/google-drive/connection', 'DELETE'),
        folders: (parentId = 'root', cursor = null, pageSize = 50) => {
            const params = new URLSearchParams({ parent_id: parentId, page_size: String(pageSize) });
            if (cursor) params.set('cursor', cursor);
            return request('/api/v1/integrations/google-drive/folders?' + params.toString());
        },
        linkFolder: (galleryId, externalFolderId, folderName) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-folder/link`, 'POST', {
                external_folder_id: externalFolderId,
                folder_name: folderName,
            }),
        createFolder: (galleryId, folderName) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-folder/create`, 'POST', { folder_name: folderName }),
        importFolder: (galleryId, linkedFolderId, cursor = null) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-folder/import`, 'POST', {
                linked_folder_id: linkedFolderId,
                ...(cursor ? { cursor } : {}),
            }),
        createUploadIntent: (galleryId, metadata) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/upload-intents`, 'POST', metadata),
        uploadFile: (galleryId, intentId, file, { onProgress, signal } = {}) => {
            const form = new FormData();
            form.append('file', file);
            if (typeof onProgress !== 'function' && !signal) {
                return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/upload-intents/${encodeURIComponent(intentId)}/file`, 'POST', form);
            }

            return new Promise(async (resolve, reject) => {
                const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
                const currentAgency = agencyId();
        const generation = tenantGeneration();
        if (generation != null) headers['X-Pixera-Tenant-Generation'] = String(generation);
                if (currentAgency) headers['X-Pixera-Agency'] = currentAgency;
                try {
                    const csrf = await fetchImpl('/sanctum/csrf-cookie', { credentials: 'same-origin', headers });
                    if (!csrf.ok) throw new StorageApiError(csrf.status, 'Session initialization failed. Please try again.');
                    const xsrfEntry = cookie().split(';').map(item => item.trim()).find(item => item.startsWith('XSRF-TOKEN='));
                    if (!xsrfEntry) throw new StorageApiError(419, 'Session initialization failed. Refresh the page and try again.');
                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', `/api/v1/galleries/${encodeURIComponent(galleryId)}/upload-intents/${encodeURIComponent(intentId)}/file`);
                    xhr.withCredentials = true;
                    Object.entries({ ...headers, 'X-XSRF-TOKEN': decodeURIComponent(xsrfEntry.slice('XSRF-TOKEN='.length)) }).forEach(([key, value]) => xhr.setRequestHeader(key, value));
                    xhr.upload.onprogress = event => {
                        if (event.lengthComputable && typeof onProgress === 'function') onProgress(event.loaded, event.total);
                    };
                    xhr.onload = () => {
                        let payload = {};
                        try { payload = xhr.responseText ? JSON.parse(xhr.responseText) : {}; } catch { /* malformed provider response */ }
                        if (xhr.status >= 200 && xhr.status < 300) resolve(payload);
                        else reject(new StorageApiError(xhr.status, payload.message || 'Storage operation failed.', payload.code || ''));
                    };
                    xhr.onerror = () => reject(new StorageApiError(0, 'Unable to reach Pixera storage service.'));
                    xhr.onabort = () => reject(new StorageApiError(0, 'Upload cancelled.'));
                    if (signal) signal.addEventListener('abort', () => xhr.abort(), { once: true });
                    xhr.send(form);
                } catch (error) {
                    reject(error instanceof StorageApiError ? error : new StorageApiError(0, 'Unable to reach Pixera storage service.'));
                }
            });
        },
        syncStatus: galleryId =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-sync/status`),
        agencySyncStatus: () =>
            request('/api/v1/integrations/google-drive/sync-status'),
        triggerSync: (galleryId, forceFullInventory = false) =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/drive-sync/run`, 'POST', {
                force_full_inventory: forceFullInventory,
            }),
        faceIndexingStatus: galleryId =>
            request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/face-indexing/status`, 'GET', undefined, {
                featureEnabled: faceIndexingEnabled,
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
