const item = (label, icon, path = null, permission = null) => ({
    label, icon, path, permission,
});

export const studioNavigation = [
    { label: 'STUDIO', items: [
        item('Dashboard', 'grid', '/dashboard', 'dashboard.view'),
        item('Tasks', 'checklist', '/tasks', 'tasks.view'),
    ] },
    { label: 'SALES', items: [
        item('Leads', 'spark', '/leads', 'leads.view'),
        item('Quotations', 'document', '/quotations', 'quotations.view'),
        item('Clients', 'people', '/clients', 'clients.view'),
        item('Payments', 'wallet', '/payments', 'payments.view'),
    ] },
    { label: 'WORKSPACE', items: [
        item('Events', 'folder', '/events', 'projects.view'),
        item('Crew', 'people', '/crew'),
        item('Cash Book', 'book', '/cashbook', 'cashbook.view'),
        item('Galleries', 'image', '/galleries', 'agency.settings.view'),
    ] },
    { label: 'AI', items: [
        item('AI Photo Selection', 'spark'),
        item('Album Studio', 'book'),
        item('Same Day Posts', 'image'),
    ] },
    { label: 'TEAM', items: [
        item('Invitations', 'mail', '/employees/invitations', 'employees.invite'),
        item('Roles & Permissions', 'shield', '/roles', 'roles.view'),
        item('Settings', 'settings', '/settings'),
    ] },
];

export function visibleStudioNavigation(capabilities = []) {
    return studioNavigation.map(group => ({
        ...group,
        items: group.items.filter(link => !link.path || link.permission === null || capabilities.includes(link.permission)),
    }));
}

export function isStudioRouteActive(link, path = '') {
    path = path.split('?')[0];
    if (!link.path) return false;
    if (link.label === 'Settings') return path === '/settings' || path.startsWith('/settings/');
    if (link.label === 'Crew' && link.path.startsWith('/crew')) return path === '/crew' || path.startsWith('/crew/');

    return path === link.path || (link.path !== '/dashboard' && path.startsWith(link.path + '/'));
}

export { initials } from '../ui/personInitials.js';
