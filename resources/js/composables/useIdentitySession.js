import { canOpenSettingsPath } from '../features/settings/settingsCatalog.js';
import { ref } from 'vue';
import { isLifecyclePath } from '../features/auth/identityLifecycle.js';
import { routePermissions, workspacePath, workspacePermission } from '../features/administration/administration.js';

// Server responses remain authoritative. Epochs prevent stale in-flight responses from restoring cleared views.
export function useIdentitySession({ api, enabled, initialPath = '/', onNavigate = () => {} }) {
    const page = ref(initialPath);
    const user = ref(null);
    const agencies = ref([]);
    const dashboard = ref(null);
    const checking = ref(enabled);
    const busy = ref(false);
    const notice = ref('');
    const error = ref('');
    const agencyError = ref('');
    const logoutFailed = ref(false);
    let epoch = 0;
    function go(path) { page.value = path; onNavigate(path); }
    function clear() { user.value = null; agencies.value = []; dashboard.value = null; }
    function deny(failure) {
        error.value = failure.message;
        if ([401, 419].includes(failure.status)) { clear(); go('/login'); return true; }
        return false;
    }
    async function fetchAgencies(ticket) {
        busy.value = true;
        dashboard.value = null;
        agencies.value = [];
        agencyError.value = '';
        try {
            const response = await api.agencies();
            if (ticket === epoch) agencies.value = response.data;
        } catch (failure) {
            if (ticket !== epoch) return;
            if (!deny(failure)) agencyError.value = failure.message;
        } finally { if (ticket === epoch) busy.value = false; }
    }
    async function fetchDashboard(ticket, path = '/dashboard', workspace = null) {
        checking.value = true;
        dashboard.value = null;
        try {
            if (workspace) {
                path = workspacePath(path, workspace.capabilities || [], workspace.workforce_enabled !== false, workspace.quotations_enabled !== false);
                if (path !== '/dashboard' || workspace.onboarding) {
                    if (ticket === epoch) { dashboard.value = { user: user.value, ...workspace }; go(path); if (path === '/agencies') await fetchAgencies(ticket); }
                    return;
                }
            }
            const response = await api.dashboard();
            if (ticket === epoch) { dashboard.value = response.data; go('/dashboard'); }
        } catch (failure) {
            if (ticket !== epoch) return;
            if (!deny(failure)) { go('/agencies'); await fetchAgencies(ticket); }
        } finally { if (ticket === epoch) checking.value = false; }
    }
    async function restore(path = page.value) {
        const ticket = ++epoch;
        page.value = path;
        if (isLifecyclePath(path)) { clear(); checking.value = false; return; }
        if (!enabled) { checking.value = false; return; }
        checking.value = true;
        error.value = '';
        dashboard.value = null;
        try {
            const response = await api.me();
            if (ticket !== epoch) return;
            user.value = response.data.user;
            if (response.data.context && path !== '/agencies') await fetchDashboard(ticket, path, response.data.workspace);
            else { go('/agencies'); await fetchAgencies(ticket); }
        } catch (failure) {
            if (ticket !== epoch) return;
            clear();
            if (path !== '/register') go('/login');
            if (![401, 419].includes(failure.status)) error.value = failure.message;
        } finally { if (ticket === epoch) checking.value = false; }
    }
    async function authenticated(identity) {
        const ticket = ++epoch;
        clear();
        user.value = identity;
        error.value = '';
        notice.value = '';
        go('/agencies');
        await fetchAgencies(ticket);
    }
    async function selectAgency(id) {
        if (busy.value) return;
        const ticket = ++epoch;
        busy.value = true;
        dashboard.value = null;
        error.value = '';
        try {
            await api.selectAgency(id);
            if (ticket === epoch) {
                const identity = await api.me();
                if (ticket === epoch) await fetchDashboard(ticket, '/dashboard', identity.data.workspace);
            }
        } catch (failure) { if (ticket === epoch) deny(failure); }
        finally { if (ticket === epoch) busy.value = false; }
    }
    async function switchAgency() {
        const ticket = ++epoch;
        error.value = '';
        go('/agencies');
        await fetchAgencies(ticket);
    }
    async function logout() {
        const ticket = ++epoch;
        clear();
        checking.value = false;
        busy.value = true;
        notice.value = '';
        go('/login');
        try {
            await api.logout();
            if (ticket === epoch) { logoutFailed.value = false; error.value = ''; notice.value = 'You have been signed out.'; }
        } catch (failure) {
            if (ticket !== epoch) return;
            if (failure.status === 401) { logoutFailed.value = false; notice.value = 'You are signed out.'; }
            else { logoutFailed.value = true; error.value = 'Sign-out could not be confirmed. Please retry.'; }
        } finally { if (ticket === epoch) busy.value = false; }
    }
    function navigate(path) {
        if ((workspacePermission(path) || canOpenSettingsPath(path, dashboard.value?.capabilities || [])) && user.value) {
            const workspace = dashboard.value;
            const workforcePath = path === '/crew' || path.startsWith('/crew/');
            const canNavigate = workspace && ((workspace.quotations_enabled === false && workspacePermission(path) === 'quotations.view') || (['projects.view','leads.view','clients.view','quotations.view'].includes(workspacePermission(path)) && workspace.capabilities?.includes(workspacePermission(path))) || canOpenSettingsPath(path, workspace.capabilities || [])
                || (workforcePath && (workspace.workforce_enabled === false || workspace.capabilities?.includes(routePermissions[path]))));
            if (canNavigate) {
                go(path);
                return;
            }
            restore(path);
            return;
        }
        epoch++; clear(); checking.value = false; busy.value = false; error.value = ''; notice.value = ''; go(path);
    }
    function registered() { navigate('/login'); notice.value = 'Your studio account was created. Verify your email before signing in. Use Verify email to request another link if needed.'; }
    function dispose() { epoch++; }
    return { page, user, agencies, dashboard, checking, busy, notice, error, agencyError, logoutFailed,
        restore, authenticated, selectAgency, switchAgency, logout, navigate, registered, dispose };
}
