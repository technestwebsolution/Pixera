import {quotationPath} from '../quotations/routes.js';
import { leadPath } from '../leads/format.js';
import { canOpenSettingsPath, settingsRoutePermissions } from '../settings/settingsCatalog.js';
import { workforcePermissions } from '../workforce/routes.js';
import { canonicalEventPath, isEventPath } from '../bookings/bookingPresentation.js';

export const routePermissions = {
    '/dashboard': 'dashboard.view',
    '/employees': 'employees.view',
    '/employees/create': 'employees.create',
    '/employees/invitations': 'employees.invite',
    '/roles': 'roles.view',
    '/roles/create': 'roles.create',
    ...settingsRoutePermissions,
    '/galleries': 'agency.settings.view',
    '/galleries/create': 'agency.settings.update',
    ...workforcePermissions,
};
export function permissionForWorkspacePath(path) {
    if (Object.hasOwn(routePermissions, path)) return routePermissions[path];
    if (/^\/galleries\/[0-9a-f-]+\/?$/i.test(path || '')) return 'agency.settings.view';
    return null;
}
export function workspacePermission(path) {
    if (/^\/tasks(?:\/[0-9a-f-]{36})?(?:\?[^#]*)?$/.test(path || '')) return 'tasks.view';
    if (/^\/cashbook(?:\?[^#]*)?$/.test(path || '')) return 'cashbook.view';
    if (/^\/payments(?:\/(?:overview|all|pending|overdue|receipts))?(?:\?[^#]*)?$/.test(path || '')) return 'payments.view';
    return isEventPath(path) ? 'projects.view' : quotationPath(path) ? 'quotations.view' : /^\/clients(?:\/[0-9a-f-]{36})?(?:\?[^#]*)?$/.test(path || '') ? 'clients.view' : leadPath(path) ? 'leads.view' : permissionForWorkspacePath(path);
}
export function workspacePath(requested, capabilities, workforceEnabled = true, quotationsEnabled = true) {
    requested = canonicalEventPath(requested);
    if(quotationsEnabled===false&&quotationPath(requested))return requested;
    if (workforceEnabled === false && Object.hasOwn(workforcePermissions, requested)) return requested;
    if (canOpenSettingsPath(requested, capabilities) || capabilities.includes(workspacePermission(requested))) return requested;
    return Object.keys(routePermissions).find(path => capabilities.includes(routePermissions[path])) || '/agencies';
}
export function validateEmployee(input) {
    const errors = {};
    if (!input.full_name?.trim()) errors.full_name = 'Enter the employee’s name.';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(input.email || '')) errors.email = 'Enter a valid email address.';
    if (!Array.isArray(input.role_ids) || !input.role_ids.length) errors.role_ids = 'Choose at least one active role.';
    return errors;
}
export const STRICT_EMAIL_PATTERN = /^[^\s@]+@(?:[^\s@.]+\.)+[^\s@.]{2,}$/;

export function validateSettings(input, options) {
    const errors = {};
    if (!input.name?.trim()) errors.name = 'Enter your studio name.';
    if (input.contact_email !== undefined && String(input.contact_email).trim() !== '' && !STRICT_EMAIL_PATTERN.test(String(input.contact_email).trim())) errors.contact_email = 'Enter a valid contact email address.';
    if (!options.timezones.includes(input.timezone)) errors.timezone = 'Choose a supported timezone.';
    if (input.currency && !options.currencies.includes(input.currency)) errors.currency = 'Choose a supported currency.';
    return errors;
}
export function toggleGroup(selected, keys) {
    return keys.every(key => selected.includes(key)) ? selected.filter(key => !keys.includes(key)) : [...new Set([...selected, ...keys])];
}
export function listQuery(filters) { return new URLSearchParams(Object.entries(filters).filter(([, value]) => value !== '' && value != null)).toString(); }
