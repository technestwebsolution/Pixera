import { formFeedback } from './formFeedback.js';

export class GalleryApiError extends Error {
    constructor(status, message, fields = {}) {
        super(message);
        this.status = status;
        this.fields = fields;
    }
}

export function createGalleryApi({
    enabled = false,
    fetchImpl = globalThis.fetch,
    cookie = () => document.cookie,
    agencyId = () => null,
    tenantGeneration = () => null,
} = {}) {
    function currentAgency() {
        return typeof agencyId === 'function' ? agencyId() : agencyId;
    }

    async function request(path, method = 'GET', body, { responseType = 'json', signal, expectedAgency } = {}) {
        if (!enabled) {
            throw new GalleryApiError(503, 'Gallery runtime is disabled.');
        }

        const headers = {
            Accept: responseType === 'blob' ? 'image/*,application/json' : 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        const agency = currentAgency();
        if (expectedAgency && expectedAgency !== agency) throw new GalleryApiError(409, 'Studio changed. Reopen this gallery before uploading.');
        const generation = typeof tenantGeneration === 'function' ? tenantGeneration() : tenantGeneration;
        if (generation != null) headers['X-Pixera-Tenant-Generation'] = String(generation);
        if (agency) {
            headers['X-Pixera-Agency'] = agency;
        }

        try {
            if (method !== 'GET') {
                const csrf = await fetchImpl('/sanctum/csrf-cookie', { credentials: 'same-origin', headers, signal });
                if (!csrf.ok) {
                    throw new GalleryApiError(csrf.status, 'Session initialization failed. Please try again.');
                }
                const xsrf = cookie().split(';').map(item => item.trim()).find(item => item.startsWith('XSRF-TOKEN='));
                if (!xsrf) {
                    throw new GalleryApiError(419, 'Session expired. Refresh the page and try again.');
                }
                headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrf.slice('XSRF-TOKEN='.length));
                if (currentAgency() !== agency) throw new GalleryApiError(409, 'Studio changed. Reopen this gallery before saving.');
                if (!(body instanceof FormData)) {
                    headers['Content-Type'] = 'application/json';
                }
            }

            const response = await fetchImpl(path, {
                method,
                headers,
                credentials: 'same-origin',
                signal,
                ...(body === undefined ? {} : { body: body instanceof FormData ? body : JSON.stringify(body) }),
            });

            if (response.ok && responseType === 'blob') {
                return response.blob();
            }

            const payload = response.status === 204 ? {} : await response.json().catch(() => ({}));
            if (!response.ok) {
                const { message, fields } = formFeedback(response.status, payload, method);
                throw new GalleryApiError(response.status, message, fields);
            }

            return payload;
        } catch (error) {
            if (error instanceof GalleryApiError || error?.name === 'AbortError') {
                throw error;
            }
            throw new GalleryApiError(0, 'Unable to reach Pixera. Check your connection and try again.');
        }
    }

    return {
        listGalleries(filters = {}) {
            const params = new URLSearchParams(
                Object.entries(filters).filter(([, value]) => value !== '' && value != null),
            ).toString();
            return request('/api/v1/galleries' + (params ? '?' + params : ''));
        },
        uploadLocal(galleryId, body, {agencyId} = {}) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/local-uploads`, 'POST', body, {expectedAgency: agencyId});
        },
        createGallery(payload) {
            return request('/api/v1/galleries', 'POST', payload);
        },
        getGallery(galleryId, options) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}`, 'GET', undefined, options);
        },
        updateGallery(galleryId, payload) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}`, 'PATCH', payload);
        },
        changeLifecycle(galleryId, payload) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/lifecycle`, 'POST', payload);
        },
        publishGallery(galleryId) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/publish`, 'POST', {});
        },
        unpublishGallery(galleryId) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/unpublish`, 'POST', {});
        },
        lockGallery(galleryId) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/lock`, 'POST', {});
        },
        unlockGallery(galleryId) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/unlock`, 'POST', {});
        },
        listAssets(galleryId, filters = {}, options) {
            const params = new URLSearchParams(
                Object.entries(filters).filter(([, value]) => value !== '' && value != null),
            ).toString();
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/assets` + (params ? '?' + params : ''), 'GET', undefined, options);
        },
        issueGrant(galleryId, payload) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/grants`, 'POST', { ...payload, share_link_only: true });
        },
        rotateShareLink(galleryId, payload = {}) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/share-link/rotate`, 'POST', { ...payload, share_link_only: true });
        },
        revokeGrant(galleryId, grantId) {
            return request(`/api/v1/galleries/${encodeURIComponent(galleryId)}/grants/${encodeURIComponent(grantId)}`, 'DELETE');
        },
        async fetchThumbnailBlobUrl(thumbnailUrl, { signal } = {}) {
            const blob = await request(thumbnailUrl, 'GET', undefined, { responseType: 'blob', signal });
            return URL.createObjectURL(blob);
        },
    };
}
