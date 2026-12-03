<script setup>
import { defineAsyncComponent, onMounted, onBeforeUnmount } from 'vue';
import LoginPage from './features/auth/pages/LoginPage.vue';
import RegisterPage from './features/auth/pages/RegisterPage.vue';
import AgencySelector from './components/auth/AgencySelector.vue';
import DashboardLayout from './layouts/DashboardLayout.vue';
import DashboardPage from './features/dashboard/pages/DashboardPage.vue';
import AdministrationPage from './features/administration/pages/AdministrationPage.vue';
import { ref } from 'vue';
import UiCard from './components/ui/UiCard.vue';
import LoadingIndicator from './components/ui/LoadingIndicator.vue';
import UiButton from './components/ui/UiButton.vue';
import { createIdentityApi } from './services/identityApi.js';
import { useIdentitySession } from './composables/useIdentitySession.js';

const dirty = ref(false);
function safeNavigate(path) { if (dirty.value && !window.confirm('Discard unsaved agency settings?')) return; dirty.value = false; navigate(path); }
const runtimeEnabled = document.getElementById('app').dataset.runtimeEnabled === 'true';
const api = createIdentityApi({ enabled: runtimeEnabled });
const preview = import.meta.env.DEV && new URLSearchParams(window.location.search).has('preview');
const DevelopmentPreview = import.meta.env.DEV ? defineAsyncComponent(() => import('./previews/DevelopmentPreview.vue')) : null;
const session = useIdentitySession({ api, enabled: runtimeEnabled && !preview, initialPath: window.location.pathname,
    onNavigate: path => { if (window.location.pathname !== path) window.history.pushState(null, '', path); window.scrollTo(0, 0); } });
const { page, user, agencies, dashboard, checking, busy, notice, error, agencyError, logoutFailed,
    authenticated, selectAgency, switchAgency, logout, navigate, registered } = session;
function popState() { if (dirty.value && !window.confirm('Discard unsaved agency settings?')) { window.history.pushState(null,'',page.value); return; } dirty.value = false; session.restore(window.location.pathname); }
function safeSwitchAgency() { if (dirty.value && !window.confirm('Discard unsaved agency settings?')) return; dirty.value = false; switchAgency(); }
window.addEventListener('popstate', popState);
onMounted(() => session.restore());
onBeforeUnmount(() => { session.dispose(); window.removeEventListener('popstate', popState); });
</script>

<template>
    <DevelopmentPreview v-if="preview" />
    <main v-else-if="checking" class="session-loading" role="status"><LoadingIndicator />Checking your workspace…</main>
    <template v-else>
        <p v-if="notice && user && dashboard" class="success-callout" role="status">{{ notice }}</p><div v-if="logoutFailed" class="global-notice" role="alert">{{ error }} <UiButton :loading="busy" @click="logout">Retry sign out</UiButton></div>
        <RegisterPage v-if="page === '/register'" :api="api" :runtime-enabled="runtimeEnabled" @registered="registered" @navigate="navigate" />
        <main v-else-if="page === '/agencies' && user" class="preview-stage"><UiCard><p v-if="error" role="alert" class="error-callout">{{ error }}</p><AgencySelector :agencies="agencies" :loading="busy" :error="agencyError" @continue="selectAgency" /><UiButton variant="secondary" class="w-full logout-agencies" :loading="busy" @click="logout">Sign out</UiButton></UiCard></main>
        <DashboardLayout v-else-if="user && dashboard" :agency-name="dashboard.agency.name" :user-label="dashboard.user.name" :capabilities="dashboard.capabilities || ['dashboard.view']" :current-path="page" :title="page === '/dashboard' ? 'Overview' : 'Agency administration'" :interactive="true" :working="busy" @navigate="safeNavigate" @logout="logout" @switch-agency="safeSwitchAgency"><DashboardPage v-if="page === '/dashboard'" :preview="false" :roles="dashboard.roles" /><AdministrationPage v-else :api="api" :page="page" :capabilities="dashboard.capabilities || []" @navigate="safeNavigate" @expired="session.restore(page)" @refresh="notice = $event; session.restore(page)" @dirty="dirty = $event" /></DashboardLayout>
        <LoginPage v-else :api="api" :runtime-enabled="runtimeEnabled" :notice="notice" :service-error="error" @authenticated="authenticated" @navigate="navigate" />
    </template>
</template>
