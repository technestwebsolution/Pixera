import { formFeedback } from './formFeedback.js';

export class IdentityApiError extends Error {
    constructor(status, message, fields = {}) {
        super(message);
        this.status = status;
        this.fields = fields;
    }
}

export function createIdentityApi({ enabled = false, fetchImpl = globalThis.fetch, cookie = () => document.cookie } = {}) {
    let agencyReference = null;
    const tenantGenerations = new Map();
    async function request(path, method = 'GET', body, extraHeaders = {}, responseType = 'json', signal) {
        if (!enabled) throw new IdentityApiError(503, 'Registration and sign-in are awaiting database activation.');
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...extraHeaders };
        const selectedAgency = headers['X-Pixera-Agency'] || agencyReference;
        const controlPlane = path === '/api/v1/me' || path === '/api/v1/agencies' || path === '/api/v1/dashboard' || path.startsWith('/api/v1/auth/');
        if (!controlPlane && selectedAgency && tenantGenerations.has(selectedAgency)) headers['X-Pixera-Tenant-Generation'] = String(tenantGenerations.get(selectedAgency));
        try {
            if (method !== 'GET') {
                if (agencyReference && !headers['X-Pixera-Agency']) headers['X-Pixera-Agency'] = agencyReference;
                const csrf = await fetchImpl('/sanctum/csrf-cookie', { credentials: 'same-origin', headers });
                if (!csrf.ok) throw new IdentityApiError(csrf.status, formFeedback(csrf.status, null, method).message);
                const token = cookie().split(';').map(item => item.trim()).find(item => item.startsWith('XSRF-TOKEN='));
                if (!token) throw new IdentityApiError(419, 'Session initialization failed. Refresh the page and try again.');
                headers['X-XSRF-TOKEN'] = decodeURIComponent(token.slice('XSRF-TOKEN='.length));
                if (!(body instanceof FormData)) headers['Content-Type'] = 'application/json';
            }
            const response = await fetchImpl(path, { method, headers, credentials: 'same-origin', signal, ...(body === undefined ? {} : { body: body instanceof FormData ? body : JSON.stringify(body) }) });
            if (response.ok && responseType === 'blob') return response.blob();
            const payload = response.status === 204 ? {} : await response.json().catch(() => ({}));
            if (!response.ok) {
                const { message, fields } = formFeedback(response.status, payload, method);
                throw new IdentityApiError(response.status, message, fields);
            }
            if (path === '/api/v1/me' || path === '/api/v1/dashboard') {
                const workspace = payload.data?.workspace || payload.data;
                if (workspace?.agency?.id && Number.isInteger(workspace.tenant?.generation)) {
                    tenantGenerations.set(workspace.agency.id, Math.max(tenantGenerations.get(workspace.agency.id) || 0, workspace.tenant.generation));
                }
            }
            return payload;
        } catch (error) {
            if (error instanceof IdentityApiError) throw error;
            throw new IdentityApiError(0, 'Unable to reach Pixera. Check your connection and try again.');
        }
    }
    return {
        tasksRequest: (path = '', method = 'GET', body, agency, signal) => {
            if (!agency || !/^(?:[a-z0-9-]+(?:\/[a-z0-9-]+)*)?(?:\?[^#]*)?$/.test(path)) throw new IdentityApiError(400, 'Invalid task request.');
            return request('/api/v1/tasks' + (path ? (path.startsWith('?') ? '' : '/') + path : ''), method, body, {'X-Pixera-Agency':agency}, 'json', signal);
        },
        tasksBlob: (path, agency) => {
            if (!agency || !/^[a-z0-9-]+\/documents\/[a-z0-9-]+$/.test(path)) throw new IdentityApiError(400, 'Invalid task photograph request.');
            return request('/api/v1/tasks/'+path, 'GET', undefined, {'X-Pixera-Agency':agency}, 'blob');
        },
        cashbookBlob: (path, agency) => {
            if (!agency || !/^expenses\/[a-z0-9-]+\/document$/.test(path)) throw new IdentityApiError(400, 'Invalid expense document request.');
            return request('/api/v1/cashbook/'+path, 'GET', undefined, {'X-Pixera-Agency':agency}, 'blob');
        },
        cashbookRequest: (path = '', method = 'GET', body, agency, signal) => {
            if (!agency || !/^(?:[a-z0-9-]+(?:\/[a-z0-9-]+)*)?(?:\?[^#]*)?$/.test(path)) throw new IdentityApiError(400, 'Invalid Cash Book request.');
            return request('/api/v1/cashbook' + (path ? (path.startsWith('?') ? '' : '/') + path : ''), method, body, {'X-Pixera-Agency':agency}, 'json', signal);
        },
        paymentsRequest: (path = '', method = 'GET', body, agency, signal) => {
            if (!agency || !/^(?:[a-z0-9-]+(?:\/[a-z0-9-]+)*)?(?:\?[^#]*)?$/.test(path)) throw new IdentityApiError(400, 'Invalid payment request.');
            return request('/api/v1/payments' + (path ? (path.startsWith('?') ? '' : '/') + path : ''), method, body, {'X-Pixera-Agency':agency}, 'json', signal);
        },
        paymentsBlob: (path, agency) => {
            if (!agency || !/^[a-z0-9-]+(?:\/[a-z0-9-]+)*$/.test(path)) throw new IdentityApiError(400, 'Invalid payment document request.');
            return request('/api/v1/payments/'+path, 'GET', undefined, {'X-Pixera-Agency':agency}, 'blob');
        },
        projectsBlob: (path, agency) => {
            if (!agency || !/^[a-z0-9-]+(?:\/[a-z0-9-]+)*$/.test(path)) throw new IdentityApiError(400,'Invalid Event document request.');
            return request('/api/v1/projects/'+path,'GET',undefined,{'X-Pixera-Agency':agency},'blob');
        },
        projectsRequest: (path = '', method = 'GET', body, agency, signal) => {
            if (!agency || !/^(?:[a-z0-9-]+(?:\/[a-z0-9-]+)*)?(?:\?[^#]*)?$/.test(path)) throw new IdentityApiError(400, 'Invalid Events request.');
            return request('/api/v1/projects' + (path && !path.startsWith('?') ? '/' : '') + path, method, body, { 'X-Pixera-Agency': agency }, 'json', signal);
        },
        quotationsRequest: (path = '', method = 'GET', body, agency, signal) => {
            if (!agency || !/^(?:[a-z0-9-]+(?:\/[a-z0-9-]+)*)?(?:\?[^#]*)?$/.test(path)) throw new IdentityApiError(400, 'Invalid quotation request.');
            return request('/api/v1/quotations' + (path ? '/' + path : ''), method, body, {'X-Pixera-Agency':agency}, 'json', signal);
        },
        quotationsBlob: (path, agency) => {
            if (!agency || !/^[a-z0-9-]+(?:\/[a-z0-9-]+)*(?:\?[^#]*)?$/.test(path)) throw new IdentityApiError(400, 'Invalid document request.');
            return request('/api/v1/quotations/'+path,'GET',undefined,{'X-Pixera-Agency':agency},'blob');
        },
        clientsRequest: (path, method = 'GET', body, agency, signal) => {
            if (!agency || !/^(?:[a-z0-9-]+(?:\/[a-z0-9-]+)*)?(?:\?[^#]*)?$/.test(path)) throw new IdentityApiError(400, 'Invalid Clients request.');
            return request('/api/v1/clients' + (path && !path.startsWith('?') ? '/' : '') + (path || ''), method, body, { 'X-Pixera-Agency': agency }, 'json', signal);
        },
        leadsRequest: (path, method = 'GET', body, agency, signal) => {
            if (!agency || !/^(?:[a-z0-9-]+(?:\/[a-z0-9-]+)*)?(?:\?[^#]*)?$/.test(path)) throw new IdentityApiError(400, 'Invalid Leads request.');
            return request('/api/v1/leads' + (path && !path.startsWith('?') ? '/' : '') + (path || ''), method, body, { 'X-Pixera-Agency': agency }, 'json', signal);
        },
        workforceRequest: (path, method, body, agency) => {
            if (!agency || !/^(crew\/(schedule|day|requests)|attendance\/(today|month|in|out)|(?:leave|holidays)(?:\/[0-9a-f-]{36})?)(?:\?[^#]*)?$/i.test(path)) {
                throw new IdentityApiError(400, 'Invalid workforce request.');
            }
            return request('/api/v1/workforce/' + path, method, body, { 'X-Pixera-Agency': agency });
        },
        settingsRequest: (path, method = 'GET', body, agency, responseType = 'json') => {
            if (typeof agency !== 'string' || !agency || !/^(studio(?:\/cover)?|notifications|watermark|lists\/(lead_sources|teams|crew_roles|deliverable_types|leave_types)(?:\/[0-9a-f-]{36})?)(?:\?[^#]*)?$/i.test(path)) throw new IdentityApiError(400, 'Invalid settings request.');
            return request('/api/v1/settings/' + path, method, body, { 'X-Pixera-Agency': agency }, responseType);
        },
        platformRequest: (path,method='GET',body,agency=null) => request('/api/v1/platform' + path,method,body,agency ? {'X-Pixera-Platform-Agency':agency} : {}),
        requestPasswordReset: email => request('/api/v1/auth/password/forgot','POST',{email}),
        resetPassword: input => request('/api/v1/auth/password/reset','POST',input),
        requestEmailVerification: email => request('/api/v1/auth/email/verification-notification','POST',{email}),
        verifyEmail: verificationUrl => request('/api/v1/auth/email/verify','POST',{verification_url:verificationUrl}),
        activateEmployee: input => request('/api/v1/auth/activation','POST',input),
        acceptInvitation: (id,token) => request('/api/v1/auth/invitations/' + encodeURIComponent(id) + '/accept','POST',{token}),
        register: data => request('/api/v1/auth/register', 'POST', data),
        login: (email, password) => request('/api/v1/auth/session', 'POST', { email, password }),
        me: async () => { const result = await request('/api/v1/me'); agencyReference = result.data?.context?.agency_id || null; return result; },
        agencies: () => request('/api/v1/agencies'),
        selectAgency: agencyId => request('/api/v1/auth/agency-context', 'PUT', { agency_id: agencyId }),
        dashboard: () => request('/api/v1/dashboard'),
        logout: () => { agencyReference = null; tenantGenerations.clear(); return request('/api/v1/auth/session', 'DELETE'); },
        settings: agency => request('/api/v1/agency/settings', 'GET', undefined, agency ? { 'X-Pixera-Agency': agency } : {}),
        agencyAudit: (query, agency) => request('/api/v1/agency/audit?' + new URLSearchParams(query), 'GET', undefined, { 'X-Pixera-Agency': agency }),

        updateSettings: (input, agency) => request('/api/v1/agency/settings','PATCH',input, agency ? { 'X-Pixera-Agency': agency } : {}),
        uploadLogo: (file, agency) => { const form = new FormData(); form.append('logo',file); return request('/api/v1/agency/logo','POST',form, agency ? { 'X-Pixera-Agency': agency } : {}); },
        removeLogo: agency => request('/api/v1/agency/logo','DELETE',undefined, agency ? { 'X-Pixera-Agency': agency } : {}),
        list: (kind, filters = {}, agency) => request('/api/v1/' + kind + '?' + new URLSearchParams(Object.entries(filters).filter(([,value]) => value !== '' && value != null)), 'GET', undefined, agency ? { 'X-Pixera-Agency': agency } : {}),
        permissions: () => request('/api/v1/permissions'),
        createEmployee: (input, invitation = false) => request(invitation ? '/api/v1/invitations' : '/api/v1/employees','POST',input),
        updateEmployee: (id,input) => request('/api/v1/employees/' + encodeURIComponent(id),'PATCH',input),
        setEmployeeStatus: (id,active) => request('/api/v1/employees/' + encodeURIComponent(id) + (active ? '/activate' : '/deactivate'),'POST'),
        invitationAction: (id,action) => { if (!['resend','revoke'].includes(action)) throw new IdentityApiError(400,'Unsupported invitation action.'); return request('/api/v1/invitations/' + encodeURIComponent(id) + '/' + action,'POST'); },
        saveRole: (input,id) => request('/api/v1/roles' + (id ? '/' + encodeURIComponent(id) : ''),id ? 'PATCH' : 'POST',input),
        deleteRole: id => request('/api/v1/roles/' + encodeURIComponent(id),'DELETE'),
    };
}
