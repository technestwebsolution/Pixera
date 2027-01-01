import { canCreateClient } from '../clients/clientConversion.js';
export const summaryMetrics = [
    { key: 'shoots', title: 'Total Shoots', icon: 'camera' },
    { key: 'clients', title: 'Total Clients', icon: 'people' },
    { key: 'revenue', title: 'Total Revenue', icon: 'wallet' },
    { key: 'pending', title: 'Total Pending Amount', icon: 'coins' },
];

export const summaryPeriods = ['Weekly', 'Monthly', 'Yearly'];

export function dashboardGreeting(name, timezone = 'UTC', instant = new Date()) {
    let zone = timezone;
    try { new Intl.DateTimeFormat('en', { timeZone: zone }).format(instant); } catch { zone = 'UTC'; }

    const hour = Number(new Intl.DateTimeFormat('en-GB', {
        timeZone: zone, hour: '2-digit', hourCycle: 'h23',
    }).format(instant));
    const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: zone, weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
    }).formatToParts(instant);
    const part = key => parts.find(item => item.type === key)?.value;

    return {
        date: (part('weekday') + ', ' + part('day') + ' ' + part('month') + ', ' + part('year')).toUpperCase(),
        greeting: name ? greeting + ', ' + name : greeting,
        timezone: zone,
    };
}

export function onboardingSteps(studioCreated = false, capabilities = [], bookingsEnabled = false) {
    const canCreateShoot = bookingsEnabled && capabilities.includes('projects.view') && capabilities.includes('projects.create');
    const canManageGalleries = capabilities.includes('agency.settings.update');
    return [
        {
            key: 'studio', title: 'Create your studio',
            description: 'Set up your studio profile and basic details.',
            state: studioCreated ? 'completed' : 'unavailable', icon: 'settings',
        },
        {
            key: 'shoot', title: 'Add your next shoot',
            description: 'Create your next booking with event details and dates.',
            action: 'Add a Shoot', path: '/events?new=1', state: canCreateShoot ? 'available' : 'unavailable', icon: 'camera',
            unavailableLabel: bookingsEnabled ? 'Permission required' : 'Events unavailable',
        },
        {
            key: 'photos', title: 'Photos of event',
            description: 'Upload and organize photos from your event.',
            action: 'Upload Photos', path: '/galleries', state: canManageGalleries ? 'available' : 'unavailable', icon: 'image',
            unavailableLabel: 'Permission required',
        },
        {
            key: 'memories', title: 'Send your client their memories',
            description: 'Share beautiful event memories with your client.',
            action: 'Create Gallery', path: '/galleries/create', state: canManageGalleries ? 'available' : 'unavailable', icon: 'folder',
            unavailableLabel: 'Permission required',
        },
    ];
}

export function onboardingProgress(steps) {
    const completed = steps.filter(step => step.state === 'completed').length;
    return {
        completed,
        total: steps.length,
        percent: steps.length ? Math.round(completed / steps.length * 100) : 0,
    };
}

export function quickActions(capabilities = [], { bookingsEnabled = false, clientsEnabled = false } = {}) {
    return [
        { label: 'Add Shoot', icon: 'camera', path: '/events?new=1', permission: 'projects.create', enabled: bookingsEnabled && capabilities.includes('projects.view') },
        { label: 'Upload Photos', icon: 'upload', path: '/galleries', permission: 'agency.settings.update' },
        { label: 'Add Client', icon: 'people', path: '/clients?new=1', permission: 'clients.create', enabled: clientsEnabled && canCreateClient(capabilities) },
        { label: 'Invite Member', icon: 'mail', path: '/employees/invitations', permission: 'employees.invite' },
        { label: 'Roles & Permissions', icon: 'shield', path: '/roles', permission: 'roles.view' },
        { label: 'Studio Settings', icon: 'settings', path: '/settings/agency', permission: 'agency.settings.view' },
    ].map(item => ({
        ...item,
        available: !!item.path && item.enabled !== false && capabilities.includes(item.permission),
    }));
}

export function displayStatistic(value) {
    if (typeof value === 'number' && Number.isFinite(value)) {
        return new Intl.NumberFormat('en-IN').format(value);
    }

    return typeof value === 'string' && value.trim() ? value : '—';
}
