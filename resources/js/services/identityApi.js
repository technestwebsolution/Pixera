export class IdentityApiError extends Error {
    constructor(status, message, fields = {}) {
        super(message);
        this.status = status;
        this.fields = fields;
    }
}

export function createIdentityApi({ enabled = false, fetchImpl = globalThis.fetch, cookie = () => document.cookie } = {}) {
    async function request(path, method = 'GET', body) {
        if (!enabled) throw new IdentityApiError(503, 'Registration and sign-in are awaiting database activation.');
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        try {
            if (method !== 'GET') {
                const csrf = await fetchImpl('/sanctum/csrf-cookie', { credentials: 'same-origin', headers });
                if (!csrf.ok) throw new IdentityApiError(csrf.status, 'Session initialization failed. Please try again.');
                const token = cookie().split(';').map(item => item.trim()).find(item => item.startsWith('XSRF-TOKEN='));
                if (!token) throw new IdentityApiError(419, 'Session initialization failed. Refresh the page and try again.');
                headers['X-XSRF-TOKEN'] = decodeURIComponent(token.slice('XSRF-TOKEN='.length));
                headers['Content-Type'] = 'application/json';
            }
            const response = await fetchImpl(path, { method, headers, credentials: 'same-origin', ...(body === undefined ? {} : { body: JSON.stringify(body) }) });
            const payload = response.status === 204 ? {} : await response.json().catch(() => ({}));
            if (!response.ok) throw new IdentityApiError(response.status, payload.message || 'The request could not be completed.', payload.errors || {});
            return payload;
        } catch (error) {
            if (error instanceof IdentityApiError) throw error;
            throw new IdentityApiError(0, 'Unable to reach Pixera. Check your connection and try again.');
        }
    }
    return {
        register: data => request('/api/v1/auth/register', 'POST', data),
        login: (email, password) => request('/api/v1/auth/session', 'POST', { email, password }),
        me: () => request('/api/v1/me'),
        agencies: () => request('/api/v1/agencies'),
        selectAgency: agencyId => request('/api/v1/auth/agency-context', 'PUT', { agency_id: agencyId }),
        dashboard: () => request('/api/v1/dashboard'),
        logout: () => request('/api/v1/auth/session', 'DELETE'),
    };
}
