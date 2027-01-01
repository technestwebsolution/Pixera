import { canOpenSettingsPath } from '../features/settings/settingsCatalog.js';
import { ref } from 'vue';
import { isLifecyclePath } from '../features/auth/identityLifecycle.js';
import { routePermissions, workspacePath, workspacePermission } from '../features/administration/administration.js';

// Server responses remain authoritative. Epochs prevent stale in-flight responses from restoring cleared views.
export function useIdentitySession({ api, enabled, initialPath = '/', onNavigate = () => {} }) {
    const page = ref(initialPath);
    const user = ref(null);
    const dashboard = ref(null);
    const checking = ref(enabled);
    const busy = ref(false);
    const notice = ref('');
    const error = ref('');
    const logoutFailed = ref(false);
    let epoch = 0;
    function go(path) { page.value = path; onNavigate(path); }
    function clear() { user.value = null; dashboard.value = null; }
    function deny(failure) {
        error.value = failure.message;
        if ([401, 419].includes(failure.status)) { clear(); go('/login'); return true; }
        return false;
    }
    async function activateSingleAgency(ticket, path = '/dashboard', allowRecovery = true) {
        busy.value = true;
        checking.value = true;
        dashboard.value = null;
        try {
            const response = await api.agencies();
            if (ticket !== epoch) return;
            const candidates = Array.isArray(response.data) ? response.data : [];
            if (candidates.length !== 1) {
                clear();
                error.value = candidates.length === 0
                    ? 'No active studio membership is available. Contact your studio administrator.'
                    : 'Your account is linked to multiple studios. Contact an administrator.';
                go('/login');
                return;
            }
            await api.selectAgency(candidates[0].id);
            const identity = await api.me();
            if (ticket === epoch) await fetchDashboard(ticket, path === '/agencies' ? '/dashboard' : path, identity.data.workspace, allowRecovery);
        } catch (failure) {
            if (ticket !== epoch) return;
            if (!deny(failure)) {
                clear();
                error.value = failure.message;
                go('/login');
            }
        } finally {
            if (ticket === epoch) {
                busy.value = false;
                checking.value = false;
            }
        }
    }
    async function fetchDashboard(ticket, path = '/dashboard', workspace = null, allowRecovery = true) {
        checking.value = true;
        dashboard.value = null;
        try {
            if (workspace) {
                path = workspacePath(path, workspace.capabilities || [], workspace.workforce_enabled !== false, workspace.quotations_enabled !== false);
                if (path !== '/dashboard' || workspace.onboarding) {
                    if (ticket === epoch) { dashboard.value = { user: user.value, ...workspace }; go(path); }
                    return;
                }
            }
            const response = await api.dashboard();
            if (ticket === epoch) { dashboard.value = response.data; go('/dashboard'); }
        } catch (failure) {
            if (ticket !== epoch) return;
            if (deny(failure)) return;
            if (allowRecovery && failure.status === 403) {
                await activateSingleAgency(ticket, path, false);
                return;
            }
            clear();
            error.value = failure.message;
            go('/login');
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
            if (response.data.context) await fetchDashboard(ticket, path === '/agencies' ? '/dashboard' : path, response.data.workspace);
            else await activateSingleAgency(ticket, path);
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
        go('/dashboard');
        await activateSingleAgency(ticket);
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
        const requiredPermission = workspacePermission(path);
        if ((requiredPermission || canOpenSettingsPath(path, dashboard.value?.capabilities || [])) && user.value) {
            const workspace = dashboard.value;
            const workforcePath = path === '/crew' || path.startsWith('/crew/');
            const canNavigate = workspace && (
                (workspace.quotations_enabled === false && requiredPermission === 'quotations.view')
                || (requiredPermission && workspace.capabilities?.includes(requiredPermission))
                || canOpenSettingsPath(path, workspace.capabilities || [])
                || (workforcePath && (workspace.workforce_enabled === false || workspace.capabilities?.includes(routePermissions[path])))
            );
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
    async function refreshWorkspace() {
        if (!enabled || !user.value) return;
        const ticket = epoch;
        try {
            const response = await api.me();
            if (ticket !== epoch || !response.data?.workspace) return;
            user.value = response.data.user;
            dashboard.value = { user: response.data.user, ...response.data.workspace };
        } catch {
            // Preserve active view on transient refresh failure.
        }
    }
    function dispose() { epoch++; }
    return { page, user, dashboard, checking, busy, notice, error, logoutFailed,
        restore, authenticated, logout, navigate, registered, refreshWorkspace, dispose };
}
