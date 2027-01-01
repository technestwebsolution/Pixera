import { formFeedback } from './formFeedback.js';

export class GuestGalleryApiError extends Error {
    constructor(status, message, code = '') {
        super(message);
        this.status = status;
        this.code = code;
    }
}

export function takeShareCredentialFragment(locationObj, historyObj) {
    if (!locationObj) return '';
    const hash = String(locationObj.hash || '');
    if (!hash || !hash.includes('c=')) return '';

    const params = new URLSearchParams(hash.replace(/^#/, ''));
    const credential = (params.get('c') || '').trim();
    if (!credential) return '';

    params.delete('c');
    const remaining = params.toString();
    const nextUrl = `${locationObj.pathname || ''}${locationObj.search || ''}${remaining ? `#${remaining}` : ''}`;
    if (historyObj && typeof historyObj.replaceState === 'function' && nextUrl) {
        historyObj.replaceState(null, '', nextUrl);
    }

    return credential;
}

export function createGuestGalleryApi({
    fetchImpl = (...args) => fetch(...args),
    cookie = () => (typeof document !== 'undefined' ? document.cookie : ''),
    enabled = true,
    recognitionEnabled = false,
} = {}) {
    async function request(
        path,
        {
            method = 'GET',
            body = undefined,
            capabilityToken = '',
            requireCapabilityHeader = false,
            idempotencyKey = '',
            requiresRecognition = false,
            signal = undefined,
        } = {},
    ) {
        if (!enabled) {
            throw new GuestGalleryApiError(503, 'Gallery access integration is currently disabled.', 'integration_disabled');
        }
        if (requiresRecognition && !recognitionEnabled) {
            throw new GuestGalleryApiError(503, 'Face recognition search is currently disabled.', 'face_recognition_disabled');
        }
        if (requireCapabilityHeader && !capabilityToken) {
            throw new GuestGalleryApiError(401, 'Gallery access capability credential is required.', 'capability_required');
        }

        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (capabilityToken) {
            headers['X-Pixera-Gallery-Token'] = String(capabilityToken);
        }
        if (idempotencyKey) {
            headers['X-Idempotency-Key'] = idempotencyKey;
        }

        try {
            if (method !== 'GET') {
                const csrf = await fetchImpl('/sanctum/csrf-cookie', {
                    credentials: 'same-origin',
                    headers,
                    ...(signal ? { signal } : {}),
                });
                if (!csrf.ok) {
                    throw new GuestGalleryApiError(csrf.status, 'Session initialization failed. Please try again.');
                }

                const xsrfEntry = cookie()
                    .split(';')
                    .map(item => item.trim())
                    .find(item => item.startsWith('XSRF-TOKEN='));
                if (!xsrfEntry) {
                    throw new GuestGalleryApiError(419, 'Session initialization failed. Refresh the page and try again.');
                }

                headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfEntry.slice('XSRF-TOKEN='.length));
                if (!(body instanceof FormData)) {
                    headers['Content-Type'] = 'application/json';
                }
            }

            const response = await fetchImpl(path, {
                method,
                headers,
                credentials: 'same-origin',
                ...(signal ? { signal } : {}),
                ...(body === undefined ? {} : { body: body instanceof FormData ? body : JSON.stringify(body) }),
            });

            const payload = response.status === 204 ? {} : await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new GuestGalleryApiError(
                    response.status,
                    formFeedback(response.status, payload, method).message,
                    payload?.code || '',
                );
            }

            if (response.status === 202 && payload && typeof payload === 'object') {
                return { ...payload, httpStatus: 202 };
            }

            return payload;
        } catch (err) {
            if (err instanceof GuestGalleryApiError) {
                throw err;
            }
            if (err?.name === 'AbortError' || signal?.aborted) {
                throw new GuestGalleryApiError(0, 'Request aborted.', 'aborted');
            }
            throw new GuestGalleryApiError(0, 'Network error while communicating with gallery service.');
        }
    }

    async function fetchAuthorizedBlobUrl(url, capabilityToken = '', options = {}) {
        const headers = {
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (capabilityToken) {
            headers['X-Pixera-Gallery-Token'] = String(capabilityToken);
        }

        try {
            const response = await fetchImpl(url, {
                method: 'GET',
                headers,
                credentials: 'same-origin',
                ...(options.signal ? { signal: options.signal } : {}),
            });
            if (!response.ok) {
                throw new GuestGalleryApiError(response.status, 'Authorized media could not be loaded.');
            }
            const blob = await response.blob();
            return URL.createObjectURL(blob);
        } catch (err) {
            if (err instanceof GuestGalleryApiError) {
                throw err;
            }
            if (err?.name === 'AbortError' || options.signal?.aborted) {
                throw new GuestGalleryApiError(0, 'Request aborted.', 'aborted');
            }
            throw new GuestGalleryApiError(0, 'Network error while loading protected media.');
        }
    }

    return {
        // Capability-fragment session-based share links (/g/{shareReference})
        redeemShareSession(shareReference, capabilityToken, options = {}) {
            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/session`, {
                method: 'POST',
                capabilityToken,
                requireCapabilityHeader: true,
                body: {},
                signal: options.signal,
            });
        },

        getShareSession(shareReference, options = {}) {
            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/session`, {
                signal: options.signal,
            });
        },

        closeShareSession(shareReference, options = {}) {
            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/session`, {
                method: 'DELETE',
                body: {},
                signal: options.signal,
            });
        },

        getShareFullGallery(shareReference, page = 1, perPage = 24, options = {}) {
            const params = new URLSearchParams({
                page: String(page),
                per_page: String(perPage),
            });
            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/full?${params}`, {
                signal: options.signal,
            });
        },

        grantShareConsent(shareReference, consentVersion = '', options = {}) {
            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/consent`, {
                method: 'POST',
                requiresRecognition: true,
                signal: options.signal,
                body: consentVersion ? { consent_version: consentVersion } : {},
            });
        },

        withdrawShareConsent(shareReference, options = {}) {
            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/consent/withdraw`, {
                method: 'POST',
                signal: options.signal,
                body: {},
            });
        },

        requestShareErasure(shareReference, options = {}) {
            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/biometric-erasure`, {
                method: 'POST',
                signal: options.signal,
                body: {},
            });
        },

        getShareErasureStatus(shareReference, options = {}) {
            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/biometric-erasure`, {
                signal: options.signal,
            });
        },

        submitShareSelfieSearch(shareReference, selfieFile, idempotencyKey, options = {}) {
            const form = new FormData();
            form.append('selfie', selfieFile);
            if (idempotencyKey) {
                form.append('idempotency_key', idempotencyKey);
            }

            return request(`/api/v1/guest-shares/${encodeURIComponent(shareReference)}/selfie-searches`, {
                method: 'POST',
                body: form,
                idempotencyKey,
                requiresRecognition: true,
                signal: options.signal,
            });
        },

        getShareSearchPage(shareReference, searchSessionId, page = 1, perPage = 24, options = {}) {
            const params = new URLSearchParams({
                page: String(page),
                per_page: String(perPage),
            });
            return request(
                `/api/v1/guest-shares/${encodeURIComponent(shareReference)}/selfie-searches/${encodeURIComponent(searchSessionId)}?${params}`,
                {
                    requiresRecognition: true,
                    signal: options.signal,
                },
            );
        },

        buildShareThumbnailUrl(shareReference, assetId, version, mode = 'full', variant = 'thumb_md', searchSessionId = '') {
            const params = new URLSearchParams({
                version: String(version),
                mode,
                variant,
            });
            if (mode === 'personalized_selfie' && searchSessionId) {
                params.set('search_session_id', searchSessionId);
            }
            return `/api/v1/guest-shares/${encodeURIComponent(shareReference)}/assets/${encodeURIComponent(assetId)}/thumbnail?${params}`;
        },

        buildShareMediaUrl(shareReference, assetId, version, mode = 'full', searchSessionId = '', download = true) {
            const params = new URLSearchParams({
                version: String(version),
                mode,
                download: download ? '1' : '0',
            });
            if (mode === 'personalized_selfie' && searchSessionId) {
                params.set('search_session_id', searchSessionId);
            }
            return `/api/v1/guest-shares/${encodeURIComponent(shareReference)}/assets/${encodeURIComponent(assetId)}/media?${params}`;
        },

        // Legacy explicit-credential guest gallery transport (/gallery/{gallery})
        getContext(galleryId, agencyId, capabilityToken, options = {}) {
            const params = new URLSearchParams({ agency_id: agencyId });
            return request(`/api/v1/gallery-access/${encodeURIComponent(galleryId)}/context?${params}`, {
                capabilityToken,
                requireCapabilityHeader: true,
                signal: options.signal,
            });
        },

        getFullGallery(galleryId, agencyId, capabilityToken, page = 1, perPage = 20, options = {}) {
            const params = new URLSearchParams({
                agency_id: agencyId,
                page: String(page),
                per_page: String(perPage),
            });
            return request(`/api/v1/gallery-access/${encodeURIComponent(galleryId)}/full?${params}`, {
                capabilityToken,
                requireCapabilityHeader: true,
                signal: options.signal,
            });
        },

        grantConsent(galleryId, agencyId, capabilityToken, consentVersion = '', options = {}) {
            return request(`/api/v1/gallery-access/${encodeURIComponent(galleryId)}/consent`, {
                method: 'POST',
                capabilityToken,
                requireCapabilityHeader: true,
                requiresRecognition: true,
                signal: options.signal,
                body: {
                    agency_id: agencyId,
                    ...(consentVersion ? { consent_version: consentVersion } : {}),
                },
            });
        },

        withdrawConsent(galleryId, agencyId, capabilityToken, options = {}) {
            return request(`/api/v1/gallery-access/${encodeURIComponent(galleryId)}/consent/withdraw`, {
                method: 'POST',
                capabilityToken,
                requireCapabilityHeader: true,
                signal: options.signal,
                body: { agency_id: agencyId },
            });
        },

        submitSelfieSearch(galleryId, agencyId, capabilityToken, selfieFile, idempotencyKey, options = {}) {
            const form = new FormData();
            form.append('agency_id', agencyId);
            form.append('selfie', selfieFile);
            if (idempotencyKey) {
                form.append('idempotency_key', idempotencyKey);
            }

            return request(`/api/v1/gallery-access/${encodeURIComponent(galleryId)}/selfie-searches`, {
                method: 'POST',
                body: form,
                capabilityToken,
                requireCapabilityHeader: true,
                idempotencyKey,
                requiresRecognition: true,
                signal: options.signal,
            });
        },

        getSearchPage(galleryId, searchSessionId, agencyId, capabilityToken, page = 1, perPage = 20, options = {}) {
            const params = new URLSearchParams({
                agency_id: agencyId,
                page: String(page),
                per_page: String(perPage),
            });
            return request(
                `/api/v1/gallery-access/${encodeURIComponent(galleryId)}/selfie-searches/${encodeURIComponent(searchSessionId)}?${params}`,
                {
                    capabilityToken,
                    requireCapabilityHeader: true,
                    requiresRecognition: true,
                    signal: options.signal,
                },
            );
        },

        buildThumbnailUrl(galleryId, assetId, agencyId, version, mode = 'full', variant = 'thumb_md', searchSessionId = '') {
            const params = new URLSearchParams({
                agency_id: agencyId,
                version: String(version),
                mode,
                variant,
            });
            if (mode === 'personalized_selfie' && searchSessionId) {
                params.set('search_session_id', searchSessionId);
            }
            return `/api/v1/gallery-access/${encodeURIComponent(galleryId)}/assets/${encodeURIComponent(assetId)}/thumbnail?${params}`;
        },

        buildMediaUrl(galleryId, assetId, agencyId, version, mode = 'full', searchSessionId = '') {
            const params = new URLSearchParams({
                agency_id: agencyId,
                version: String(version),
                mode,
            });
            if (mode === 'personalized_selfie' && searchSessionId) {
                params.set('search_session_id', searchSessionId);
            }
            return `/api/v1/gallery-access/${encodeURIComponent(galleryId)}/assets/${encodeURIComponent(assetId)}/media?${params}`;
        },

        fetchAuthorizedBlobUrl,
    };
}
