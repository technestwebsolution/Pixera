const tabs = [
    ['studio', 'Studio', 'agency.settings.view'],
    ['plan', 'Plan', 'agency.settings.view'],
    ['referrals', 'Invite a Studio', 'agency.settings.view'],
    ['people', 'People', 'employees.view'],
    ['notifications', 'Notifications', null],
    ['watermark', 'Watermark', 'agency.settings.view'],
    ['lists', 'Lists', 'agency.settings.view'],
    ['google-drive', 'Google Drive', 'agency.settings.view'],
    ['import', 'Excel Import', 'agency.settings.view'],
    ['ai-assistant', 'AI Assistant', 'agency.settings.view'],
    ['activity-log', 'Activity Log', 'audit.view'],
];

export const settingsTabs = Object.freeze(tabs.map(([key, label, permission]) => Object.freeze({
    key, label, permission, path: '/settings/' + key,
})));

export const masterListCategories = Object.freeze(['lead_sources', 'teams', 'crew_roles', 'deliverable_types', 'leave_types']);

export const notificationTopics = Object.freeze([
    'enquiries', 'messages', 'tasks', 'shoot_reminders', 'meeting_reminders',
    'deliverables', 'payments_due', 'leave_expenses', 'partners', 'subscription_expiry',
]);

// Presentation only. The server independently authorizes every request.
export function settingsNavigation(capabilities = []) {
    return settingsTabs.map(tab => ({ ...tab, visible: tab.permission === null || capabilities.includes(tab.permission) }));
}

export function settingsTabForPath(path) {
    if (path === '/settings/agency' || path === '/settings') return settingsTabs[0];
    return settingsTabs.find(tab => tab.path === path) ?? null;
}

export const settingsRoutePermissions = {
    '/settings/agency': settingsTabs[0].permission,
    '/settings': settingsTabs[0].permission,
    ...Object.fromEntries(settingsTabs.map(tab => [tab.path, tab.permission])),
};

export function canOpenSettingsPath(path, capabilities) {
    return Object.hasOwn(settingsRoutePermissions, path)
        && (settingsRoutePermissions[path] === null || capabilities.includes(settingsRoutePermissions[path]));
}
