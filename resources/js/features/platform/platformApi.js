import { createIdentityApi } from '../../services/identityApi.js';
export function createPlatformApi(options = {}) {
    const shared = createIdentityApi(options);
    return {
        login: (email,password) => shared.platformRequest('/auth/session','POST',{email,password}),
        me: () => shared.platformRequest('/me'),
        logout: () => shared.platformRequest('/auth/session','DELETE'),
        get: path => shared.platformRequest(path),
        mutate: (path,method,input,agency=null) => shared.platformRequest(path,method,input,agency),
    };
}
export const platformNavigation = [
    ['/platform/dashboard','Dashboard','platform.dashboard.view'],
    ['/platform/agencies','Agencies','platform.agencies.view'],
    ['/platform/audit','Audit history','platform.audit.view'],
    ['/platform/settings','Settings','platform.settings.view'],
];
export const platformMetricLabels = {agencies:'Total agencies',active_agencies:'Active agencies',suspended_agencies:'Suspended agencies',global_users:'Global identities',memberships:'Agency memberships',active_memberships:'Active memberships',pending_memberships:'Pending employees'};
export function platformEndpoint(path,filters={}) {
    const suffix=path.replace(/^\/platform/,'') || '/dashboard';
    const endpoint=suffix==='/audit'?'/audit-events':suffix;
    return endpoint + (Object.keys(filters).length ? '?' + new URLSearchParams(Object.entries(filters).filter(([,v])=>v!==''&&v!=null)) : '');
}
