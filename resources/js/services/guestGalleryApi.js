export class GuestGalleryApiError extends Error {
    constructor(status, message, code = '') {
        super(message);
        this.status = status;
        this.code = code;
    }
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
        if (!capabilityToken) {
            throw new GuestGalleryApiError(401, 'Gallery access capability credential is required.', 'capability_required');
        }

        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-Pixera-Gallery-Token': String(capabilityToken),
        };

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
                    payload?.message || 'Gallery request could not be completed.',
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

    return {
        getContext(galleryId, agencyId, capabilityToken, options = {}) {
            const params = new URLSearchParams({ agency_id: agencyId });
            return request(`/api/v1/gallery-access/${encodeURIComponent(galleryId)}/context?${params}`, {
                capabilityToken,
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
                signal: options.signal,
            });
        },

        grantConsent(galleryId, agencyId, capabilityToken, consentVersion = '', options = {}) {
            return request(`/api/v1/gallery-access/${encodeURIComponent(galleryId)}/consent`, {
                method: 'POST',
                capabilityToken,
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

        async fetchAuthorizedBlobUrl(url, capabilityToken, options = {}) {
            try {
                const response = await fetchImpl(url, {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Pixera-Gallery-Token': String(capabilityToken),
                    },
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
        },
    };
}
