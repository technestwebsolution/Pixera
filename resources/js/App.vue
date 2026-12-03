<script setup>
import { defineAsyncComponent, onMounted, onBeforeUnmount } from 'vue';
import LoginPage from './features/auth/pages/LoginPage.vue';
import RegisterPage from './features/auth/pages/RegisterPage.vue';
import AgencySelector from './components/auth/AgencySelector.vue';
import DashboardLayout from './layouts/DashboardLayout.vue';
import DashboardPage from './features/dashboard/pages/DashboardPage.vue';
import UiCard from './components/ui/UiCard.vue';
import LoadingIndicator from './components/ui/LoadingIndicator.vue';
import UiButton from './components/ui/UiButton.vue';
import { createIdentityApi } from './services/identityApi.js';
import { useIdentitySession } from './composables/useIdentitySession.js';

const runtimeEnabled = document.getElementById('app').dataset.runtimeEnabled === 'true';
const api = createIdentityApi({ enabled: runtimeEnabled });
const preview = import.meta.env.DEV && new URLSearchParams(window.location.search).has('preview');
const DevelopmentPreview = import.meta.env.DEV ? defineAsyncComponent(() => import('./previews/DevelopmentPreview.vue')) : null;
const session = useIdentitySession({ api, enabled: runtimeEnabled && !preview, initialPath: window.location.pathname,
    onNavigate: path => { if (window.location.pathname !== path) window.history.pushState(null, '', path); window.scrollTo(0, 0); } });
const { page, user, agencies, dashboard, checking, busy, notice, error, agencyError, logoutFailed,
    authenticated, selectAgency, switchAgency, logout, navigate, registered } = session;
function popState() { session.restore(window.location.pathname); }
window.addEventListener('popstate', popState);
onMounted(() => session.restore());
onBeforeUnmount(() => { session.dispose(); window.removeEventListener('popstate', popState); });
</script>

<template>
    <DevelopmentPreview v-if="preview" />
    <main v-else-if="checking" class="session-loading" role="status"><LoadingIndicator />Checking your workspace…</main>
    <template v-else>
        <div v-if="logoutFailed" class="global-notice" role="alert">{{ error }} <UiButton :loading="busy" @click="logout">Retry sign out</UiButton></div>
        <RegisterPage v-if="page === '/register'" :api="api" :runtime-enabled="runtimeEnabled" @registered="registered" @navigate="navigate" />
        <main v-else-if="page === '/agencies' && user" class="preview-stage"><UiCard><p v-if="error" role="alert" class="error-callout">{{ error }}</p><AgencySelector :agencies="agencies" :loading="busy" :error="agencyError" @continue="selectAgency" /><UiButton variant="secondary" class="w-full logout-agencies" :loading="busy" @click="logout">Sign out</UiButton></UiCard></main>
        <DashboardLayout v-else-if="page === '/dashboard' && user && dashboard" :agency-name="dashboard.agency.name" :user-label="dashboard.user.name" :interactive="true" :working="busy" @logout="logout" @switch-agency="switchAgency"><DashboardPage :preview="false" :roles="dashboard.roles" /></DashboardLayout>
        <LoginPage v-else :api="api" :runtime-enabled="runtimeEnabled" :notice="notice" :service-error="error" @authenticated="authenticated" @navigate="navigate" />
    </template>
</template>
