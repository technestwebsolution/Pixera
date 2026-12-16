import { workspacePermission } from '../features/administration/administration.js';
import { canOpenSettingsPath } from '../features/settings/settingsCatalog.js';

export function parentPage(page, capabilities) {
    const path = page.split('?')[0];
    const candidates = [];
    if (path.startsWith('/quotations/templates/')) candidates.push('/quotations/templates');
    if (path.startsWith('/crew/attendance/')) candidates.push('/crew/attendance');
    if (path === '/employees' || path === '/roles') candidates.push('/settings/people');
    if (path.startsWith('/settings/')) {
        if (!['/settings/agency', '/settings/studio'].includes(path)) candidates.push('/settings');
    } else if (path.split('/').length > 2 || path !== page) {
        candidates.push('/' + path.split('/')[1]);
    }
    candidates.push('/dashboard');
    return candidates.find(candidate => candidate !== page &&
        (capabilities.includes(workspacePermission(candidate)) || canOpenSettingsPath(candidate, capabilities)));
}

export function createWorkspaceHistory(browser, isInternal = workspacePermission) {
    const { history, location } = browser;
    let scope = null;
    let replacing = false;

    function record(path, agency) {
        const current = location.pathname + location.search;
        if (path !== current) {
            if (replacing) {
                history.replaceState(null, '', path);
            } else if (agency && agency === scope && path.split('?')[0] === location.pathname) {
                // Search and pagination changes belong to the current page.
                history.replaceState(history.state, '', path);
            } else {
                const internal = agency && agency === scope && isInternal(current);
                history.pushState(internal ? { pixeraBack: agency } : null, '', path);
            }
        }
        replacing = false;
        scope = agency;
        browser.scrollTo(0, 0);
    }

    function hasPrevious(agency) {
        return !!agency && history.state?.pixeraBack === agency;
    }

    function back(agency, fallback, navigate) {
        if (hasPrevious(agency)) {
            history.back();
        } else if (fallback) {
            replacing = true;
            navigate(fallback);
        }
    }

    return { record, hasPrevious, back };
}
