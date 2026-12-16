import { IdentityApiError } from '../../../services/identityApi.js';
import { masterListCategories } from '../settingsCatalog.js';

export function createSettingsApi(identityApi, { enabled = false, agency } = {}) {
    function request(path, method = 'GET', body, responseType = 'json', capturedAgency = undefined) {
        if (!enabled) return Promise.reject(new IdentityApiError(503, 'Settings configuration is awaiting schema and interface activation.'));
        const scope = capturedAgency ?? (typeof agency === 'function' ? agency() : agency);
        if (typeof scope !== 'string' || !scope) return Promise.reject(new IdentityApiError(409, 'Select and verify a studio before opening settings.'));
        return identityApi.settingsRequest(path, method, body, scope, responseType);
    }
    function listPath(category, filters = {}) {
        if (!masterListCategories.includes(category)) throw new IdentityApiError(400, 'Unsupported list category.');
        return 'lists/' + category + '?' + new URLSearchParams(Object.entries(filters).filter(([, value]) => value !== '' && value != null));
    }
    return {
        brand: scope => request('studio', 'GET', undefined, 'json', scope),
        saveBrand: (input, scope) => request('studio', 'PATCH', input, 'json', scope),
        notifications: scope => request('notifications', 'GET', undefined, 'json', scope),
        saveNotifications: (input, scope) => request('notifications', 'PATCH', input, 'json', scope),
        watermark: scope => request('watermark', 'GET', undefined, 'json', scope),
        saveWatermark: (input, scope) => request('watermark', 'PATCH', input, 'json', scope),
        list: (category, filters) => request(listPath(category, filters)),
        saveItem: (category, input, id = null) => {
            if (!masterListCategories.includes(category)) throw new IdentityApiError(400, 'Unsupported list category.');
            return request('lists/' + category + (id ? '/' + encodeURIComponent(id) : ''), id ? 'PATCH' : 'POST', input);
        },
    };
}
