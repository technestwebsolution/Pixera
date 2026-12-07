<script setup>
import { defineAsyncComponent, onMounted, onBeforeUnmount } from 'vue';
import LoginPage from './features/auth/pages/LoginPage.vue';
import RegisterPage from './features/auth/pages/RegisterPage.vue';
import AgencySelector from './components/auth/AgencySelector.vue';
import { computed, ref, reactive, watch } from 'vue';
import IdentityLifecyclePage from './features/auth/pages/IdentityLifecyclePage.vue';
import { isLifecyclePath, takeLifecycleProof } from './features/auth/identityLifecycle.js';
import UiCard from './components/ui/UiCard.vue';
import LoadingIndicator from './components/ui/LoadingIndicator.vue';
import UiButton from './components/ui/UiButton.vue';
import { createIdentityApi } from './services/identityApi.js';
import { useIdentitySession } from './composables/useIdentitySession.js';

const DashboardLayout = defineAsyncComponent(() => import('./layouts/DashboardLayout.vue'));
const DashboardPage = defineAsyncComponent(() => import('./features/dashboard/pages/DashboardPage.vue'));
const AdministrationPage = defineAsyncComponent(() => import('./features/administration/pages/AdministrationPage.vue'));

const QuotationsWorkspace = defineAsyncComponent(() => import('./features/quotations/QuotationsWorkspace.vue'));
const ClientsWorkspace = defineAsyncComponent(() => import('./features/clients/ClientsWorkspace.vue'));
const LeadsWorkspace = defineAsyncComponent(() => import('./features/leads/LeadsWorkspace.vue'));
const WorkforceLayout = defineAsyncComponent(() => import('./features/workforce/WorkforceLayout.vue'));
const SettingsLayout = defineAsyncComponent(() => import('./features/settings/SettingsLayout.vue'));
const settingsEnabled = document.getElementById('app').dataset.settingsConfiguration === 'true';
const attendancePreferences = document.getElementById('app').dataset.attendancePreferences === 'true';

const lifecycleProof = reactive(takeLifecycleProof(window.location,window.history));
const lifecycleEnabled = document.getElementById('app').dataset.lifecycleEnabled === 'true';
const proofApproved = document.getElementById('app').dataset.proofApproved === 'true';
const deliveryMode = document.getElementById('app').dataset.deliveryMode || 'simulated';
function clearLifecycleProof() { lifecycleProof.token = ''; lifecycleProof.verification_url = ''; lifecycleProof.email = ''; lifecycleProof.invitation_id = ''; lifecycleProof.valid = false; }
function finishLifecycle(path) { clearLifecycleProof(); if(path === '/agencies') session.restore(path); else session.navigate(path); }
function leaveLifecycle(path) { clearLifecycleProof(); navigate(path); }
const dirty = ref(false);
function safeNavigate(path) { if (dirty.value && !window.confirm('Discard unsaved changes?')) return; dirty.value = false; navigate(path); }
const runtimeEnabled = document.getElementById('app').dataset.runtimeEnabled === 'true';
const api = createIdentityApi({ enabled: runtimeEnabled });
const preview = import.meta.env.DEV && new URLSearchParams(window.location.search).has('preview');
const DevelopmentPreview = import.meta.env.DEV ? defineAsyncComponent(() => import('./previews/DevelopmentPreview.vue')) : null;
const session = useIdentitySession({ api, enabled: runtimeEnabled && !preview, initialPath: window.location.pathname + window.location.search,
    onNavigate: path => { if (window.location.pathname + window.location.search !== path) window.history.pushState(null, '', path); window.scrollTo(0, 0); } });
const { page, user, agencies, dashboard, checking, busy, notice, error, agencyError, logoutFailed,
    authenticated, selectAgency, switchAgency, logout, navigate, registered } = session;
const quotationsPath = computed(() => /^\/quotations(?:\/|\?|$)/.test(page.value));
const clientsPath = computed(() => /^\/clients(?:\/|\?|$)/.test(page.value));
const leadsPath = computed(() => page.value === '/leads' || page.value.startsWith('/leads/') || page.value.startsWith('/leads?'));
const settingsPath = computed(() => page.value === '/settings' || page.value.startsWith('/settings/'));
const workforcePath = computed(() => page.value === '/crew' || page.value.startsWith('/crew/'));
watch(page, (current,previous) => { if(isLifecyclePath(previous) && !isLifecyclePath(current)) clearLifecycleProof(); });
function popState() { if (dirty.value && !window.confirm('Discard unsaved changes?')) { window.history.pushState(null,'',page.value); return; } dirty.value = false; session.restore(window.location.pathname + window.location.search); }
function safeSwitchAgency() { if (dirty.value && !window.confirm('Discard unsaved changes?')) return; dirty.value = false; switchAgency(); }
window.addEventListener('popstate', popState);
onMounted(() => session.restore());
onBeforeUnmount(() => { clearLifecycleProof(); session.dispose(); window.removeEventListener('popstate', popState); });
</script>

<template>
    <DevelopmentPreview v-if="preview" />
    <main v-else-if="checking" class="session-loading" role="status"><LoadingIndicator />Checking your workspace…</main>
    <template v-else>
        <p v-if="notice && user && dashboard" class="success-callout" role="status">{{ notice }}</p><div v-if="logoutFailed" class="global-notice" role="alert">{{ error }} <UiButton :loading="busy" @click="logout">Retry sign out</UiButton></div>
        <IdentityLifecyclePage v-if="isLifecyclePath(page)" :key="page" :api="api" :page="page" :proof="lifecycleProof" :enabled="lifecycleEnabled" :proof-approved="proofApproved" :delivery-mode="deliveryMode" @completed="finishLifecycle" @navigate="leaveLifecycle" @consumed="clearLifecycleProof" /><RegisterPage v-else-if="page === '/register'" :api="api" :runtime-enabled="runtimeEnabled" @registered="registered" @navigate="navigate" />
        <main v-else-if="page === '/agencies' && user" class="preview-stage"><UiCard><p v-if="error" role="alert" class="error-callout">{{ error }}</p><AgencySelector :agencies="agencies" :loading="busy" :error="agencyError" @continue="selectAgency" /><UiButton variant="secondary" class="w-full logout-agencies" :loading="busy" @click="logout">Sign out</UiButton></UiCard></main>
        <DashboardLayout
            v-else-if="user && dashboard"
            :agency-id="dashboard.agency.id"
            :agency-name="dashboard.agency.name"
            :agency-logo="dashboard.agency.logo_url"
            :roles="dashboard.roles || []"
            :user-label="dashboard.user.name"
            :capabilities="dashboard.capabilities || []"
            :current-path="page"
            :title="page === '/dashboard' ? 'Dashboard' : quotationsPath ? 'Quotations' : clientsPath ? 'Clients' : leadsPath ? 'Leads' : settingsPath ? 'Settings' : workforcePath ? (page.startsWith('/crew/attendance') ? 'Attendance' : 'Crew') : 'Agency administration'"
            :interactive="true"
            :working="busy"
            @navigate="safeNavigate"
            @logout="logout"
            @switch-agency="safeSwitchAgency"
        >
            <DashboardPage
                v-if="page === '/dashboard'"
                :preview="false"
                :roles="dashboard.roles"
                :user-name="dashboard.user.name"
                :timezone="dashboard.agency.timezone || 'UTC'"
                :onboarding="dashboard.onboarding"
                :capabilities="dashboard.capabilities || []"
                :working="busy"
                @navigate="safeNavigate"
            />
            <QuotationsWorkspace :enabled="dashboard.quotations_enabled !== false" v-else-if="quotationsPath" :key="dashboard.agency.id" :api="api" :page="page" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" @navigate="safeNavigate" @dirty="dirty = $event" />
            <ClientsWorkspace v-else-if="clientsPath" :key="dashboard.agency.id" :page="page" :api="api" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" @navigate="safeNavigate" @dirty="dirty = $event" />
            <LeadsWorkspace v-else-if="leadsPath" :key="dashboard.agency.id" :page="page" :api="api"
                :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" @navigate="safeNavigate" @dirty="dirty = $event" />
            <WorkforceLayout
                v-else-if="workforcePath"
                :key="dashboard.agency.id"
                :api="api"
                :page="page"
                :enabled="dashboard.workforce_enabled !== false"
                :agency="dashboard.agency"
                :capabilities="dashboard.capabilities || []"
                @navigate="safeNavigate"
            />
            <SettingsLayout
                v-else-if="settingsPath"
                :key="dashboard.agency.id"
                :api="api" :page="page" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []"
                :enabled="settingsEnabled" :attendance-preferences="attendancePreferences"
                @navigate="safeNavigate" @dirty="dirty = $event"
            />
            <AdministrationPage
                v-else
                :api="api"
                :page="page"
                :capabilities="dashboard.capabilities || []"
                @navigate="safeNavigate"
                @expired="session.restore(page)"
                @refresh="notice = $event; session.restore(page)"
                @dirty="dirty = $event"
            />
        </DashboardLayout>
        <LoginPage v-else :api="api" :runtime-enabled="runtimeEnabled" :notice="notice" :service-error="error" :lifecycle-enabled="lifecycleEnabled" @authenticated="authenticated" @navigate="navigate" />
    </template>
</template>
