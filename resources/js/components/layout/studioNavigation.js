import { workforcePermissions } from '../../features/workforce/routes.js';

const item = (label, icon, path = null, permission = null) => ({
    label, icon, path, permission,
});

export const studioNavigation = [
    { label: 'STUDIO', items: [
        item('Dashboard', 'grid', '/dashboard', 'dashboard.view'),
        item('Tasks', 'checklist'),
    ] },
    { label: 'SALES', items: [
        item('Leads', 'spark'),
        item('Quotations', 'document'),
        item('Clients', 'people'),
        item('Payments', 'wallet'),
    ] },
    { label: 'WORKSPACE', items: [
        item('Projects', 'folder'),
        item('Crew', 'people', '/employees', 'employees.view'),
        item('Cash Book', 'book'),
        item('Galleries', 'image'),
        item('Partners', 'handshake'),
    ] },
    { label: 'AI', items: [
        item('AI Photo Selection', 'spark'),
        item('Album Studio', 'book'),
        item('Same Day Posts', 'image'),
        item('AI Tokens', 'coins'),
    ] },
    { label: 'TEAM', items: [
        item('Invitations', 'mail', '/employees/invitations', 'employees.invite'),
        item('Roles & Permissions', 'shield', '/roles', 'roles.view'),
        item('Settings', 'settings', '/settings/studio', 'agency.settings.view'),
    ] },
];

export function visibleStudioNavigation(capabilities = []) {
    return studioNavigation.map(group => ({
        ...group,
        items: group.items.map(link => {
            if (link.label === 'Settings') return { ...link, path: capabilities.includes('agency.settings.view') ? '/settings/studio' : '/settings/notifications', permission: null };
            if (link.label !== 'Crew') return link;
            const entry = Object.entries(workforcePermissions).find(([, permission]) => capabilities.includes(permission));
            return entry ? { ...link, path: entry[0], permission: entry[1] } : link;
        }).filter(link => !link.path || link.permission === null || capabilities.includes(link.permission)),
    }));
}

export function isStudioRouteActive(link, path = '') {
    if (!link.path) return false;
    if (link.label === 'Settings') return path === '/settings' || path.startsWith('/settings/');
    if (link.label === 'Crew' && link.path.startsWith('/crew')) return path === '/crew' || path.startsWith('/crew/');
    if (link.label === 'Crew' && path.startsWith('/employees/invitations')) return false;

    return path === link.path || (link.path !== '/dashboard' && path.startsWith(link.path + '/'));
}

export { initials } from '../ui/personInitials.js';
