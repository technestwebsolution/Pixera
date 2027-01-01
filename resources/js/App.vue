<script setup>
import { defineAsyncComponent, onMounted, onBeforeUnmount } from 'vue';
import LoginPage from './features/auth/pages/LoginPage.vue';
import { createWorkspaceHistory, parentPage } from './composables/workspaceHistory.js';
import RegisterPage from './features/auth/pages/RegisterPage.vue';
import TenantAvailability from './components/layout/TenantAvailability.vue';
import { computed, ref, reactive, watch } from 'vue';
import IdentityLifecyclePage from './features/auth/pages/IdentityLifecyclePage.vue';
import { isLifecyclePath, takeLifecycleProof } from './features/auth/identityLifecycle.js';
import GuestGalleryPage from './features/guestGallery/pages/GuestGalleryPage.vue';
import LoadingIndicator from './components/ui/LoadingIndicator.vue';
import UiButton from './components/ui/UiButton.vue';
import { createIdentityApi } from './services/identityApi.js';
import { createStorageApi } from './services/storageApi.js';
import { createGalleryApi } from './services/galleryApi.js';
import { createGuestGalleryApi, takeShareCredentialFragment } from './services/guestGalleryApi.js';
import { useIdentitySession } from './composables/useIdentitySession.js';

const DashboardLayout = defineAsyncComponent(() => import('./layouts/DashboardLayout.vue'));
const DashboardPage = defineAsyncComponent(() => import('./features/dashboard/pages/DashboardPage.vue'));
const AdministrationPage = defineAsyncComponent(() => import('./features/administration/pages/AdministrationPage.vue'));
const GalleryListPage = defineAsyncComponent(() => import('./features/galleries/pages/GalleryListPage.vue'));
const GalleryDetailPage = defineAsyncComponent(() => import('./features/galleries/pages/GalleryDetailPage.vue'));

const TasksWorkspace = defineAsyncComponent(() => import('./features/tasks/TasksWorkspace.vue'));
const CashBookWorkspace = defineAsyncComponent(() => import('./features/cashbook/CashBookWorkspace.vue'));
const PaymentsWorkspace = defineAsyncComponent(() => import('./features/payments/PaymentsWorkspace.vue'));
const EventsWorkspace = defineAsyncComponent(() => import('./features/bookings/EventsWorkspace.vue'));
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
const localGalleriesEnabled = document.querySelector('meta[name="pixera-local-galleries-enabled"]')?.content === 'true';
const storageEnabled = document.querySelector('meta[name="pixera-storage-enabled"]')?.content === 'true';
const pdfImportEnabled = document.querySelector('meta[name="pixera-pdf-import-enabled"]')?.content === 'true';
const recognitionEnabled = document.querySelector('meta[name="pixera-face-recognition-enabled"]')?.content === 'true';
const shareMatch = window.location.pathname.match(/^\/g\/([A-Za-z0-9_-]{12,64})\/?$/);
const guestShareReference = shareMatch ? shareMatch[1] : '';
const guestShareCredential = guestShareReference ? takeShareCredentialFragment(window.location, window.history) : '';
const galleryMatch = window.location.pathname.match(/^\/gallery\/([0-9a-f-]+)\/?$/i);
const guestGalleryId = galleryMatch ? galleryMatch[1] : '';
const guestQuery = galleryMatch ? new URLSearchParams(window.location.search) : null;
const guestInitialAgencyId = guestQuery?.get('agency_id') || '';
const isGuestRoute = Boolean(guestShareReference || guestGalleryId);
const guestGalleryApi = createGuestGalleryApi({
    enabled: storageEnabled || recognitionEnabled || localGalleriesEnabled,
    recognitionEnabled,
});
const storageApi = createStorageApi({
    enabled: runtimeEnabled && storageEnabled,
    faceIndexingEnabled: runtimeEnabled && recognitionEnabled,
    faceStatusEnabled: runtimeEnabled && (storageEnabled || recognitionEnabled),
    tenantGeneration: () => dashboard.value?.tenant?.generation ?? null,
    agencyId: () => dashboard.value?.agency?.id || null,
});
const galleryApi = createGalleryApi({
    enabled: runtimeEnabled,
    tenantGeneration: () => dashboard.value?.tenant?.generation ?? null,
    agencyId: () => dashboard.value?.agency?.id || null,
});
const driveReturn = new URLSearchParams(window.location.search);
const driveReturnPath = /^\/settings\/(?:agency|google-drive)$|^\/galleries\/[0-9a-f-]{36}$/i.test(window.location.pathname);
if (driveReturnPath && (driveReturn.has('drive_status') || driveReturn.has('drive_error'))) {
    driveReturn.delete('drive_status');
    driveReturn.delete('drive_error');
    const query = driveReturn.toString();
    window.history.replaceState(null, '', window.location.pathname + (query ? '?' + query : ''));
}
const workspaceHistory = createWorkspaceHistory(window);
const session = useIdentitySession({ api, enabled: runtimeEnabled && !preview && !isGuestRoute, initialPath: window.location.pathname + window.location.search,
    onNavigate: path => workspaceHistory.record(path, dashboard.value?.agency?.id) });
const { page, user, dashboard, checking, busy, notice, error, logoutFailed,
    authenticated, logout, navigate, registered, refreshWorkspace } = session;
const fallback = computed(() => parentPage(page.value, dashboard.value?.capabilities || []));
function back() {
    if (dirty.value && !window.confirm('Discard unsaved changes?')) return;
    dirty.value = false;
    workspaceHistory.back(dashboard.value?.agency.id, fallback.value, navigate);
}
const eventsPath = computed(() => /^\/(?:events|projects)(?:\/|\?|$)/.test(page.value));
const quotationsPath = computed(() => /^\/quotations(?:\/|\?|$)/.test(page.value));
const clientsPath = computed(() => /^\/clients(?:\/|\?|$)/.test(page.value));
const leadsPath = computed(() => page.value === '/leads' || page.value.startsWith('/leads/') || page.value.startsWith('/leads?'));
const settingsPath = computed(() => page.value === '/settings' || page.value.startsWith('/settings/'));
const workforcePath = computed(() => page.value === '/crew' || page.value.startsWith('/crew/'));
const activeGalleryId = computed(() => {
    const match = page.value.match(/^\/galleries\/([0-9a-f-]+)\/?$/i);
    return match ? match[1] : '';
});
const pageTitle = computed(() => {
    if (page.value === '/dashboard') return 'Dashboard';
    if (/^\/tasks(?:\/|\?|$)/.test(page.value)) return 'Tasks';
    if (/^\/cashbook(?:\?|$)/.test(page.value)) return 'Cash Book';
    if (/^\/payments(?:\/|\?|$)/.test(page.value)) return 'Payments & receipts';
    if (eventsPath.value) return page.value.startsWith('/events/calendar') ? 'Events calendar' : 'Events';
    if (quotationsPath.value) return 'Quotations';
    if (clientsPath.value) return 'Clients';
    if (leadsPath.value) return 'Leads';
    if (workforcePath.value) return page.value.startsWith('/crew/attendance') ? 'Attendance' : 'Crew';
    if (settingsPath.value) return page.value === '/settings/google-drive' ? 'Studio settings & Google Drive' : 'Settings';
    if (page.value === '/galleries/create') return 'Create gallery';
    if (page.value === '/galleries') return 'Galleries';
    if (activeGalleryId.value) return 'Gallery details';
    return 'Agency administration';
});
watch(page, (current,previous) => { if(isLifecyclePath(previous) && !isLifecyclePath(current)) clearLifecycleProof(); });
function popState() { if (dirty.value && !window.confirm('Discard unsaved changes?')) { window.history.pushState(null,'',page.value); return; } dirty.value = false; session.restore(window.location.pathname + window.location.search); }
window.addEventListener('popstate', popState);
onMounted(() => {
    if (!isGuestRoute) {
        session.restore();
    }
});
onBeforeUnmount(() => { clearLifecycleProof(); session.dispose(); window.removeEventListener('popstate', popState); });
</script>

<template>
    <DevelopmentPreview v-if="preview" />
    <GuestGalleryPage
        v-else-if="isGuestRoute"
        :guest-api="guestGalleryApi"
        :share-reference="guestShareReference"
        :initial-share-credential="guestShareCredential"
        :gallery-id="guestGalleryId"
        :initial-agency-id="guestInitialAgencyId"
    />
    <main v-else-if="checking" class="session-loading" role="status"><LoadingIndicator />Checking your workspace…</main>
    <template v-else>
        <p v-if="notice && user && dashboard" class="success-callout" role="status">{{ notice }}</p><div v-if="logoutFailed" class="global-notice" role="alert">{{ error }} <UiButton :loading="busy" @click="logout">Retry sign out</UiButton></div>
        <IdentityLifecyclePage v-if="isLifecyclePath(page)" :key="page" :api="api" :page="page" :proof="lifecycleProof" :enabled="lifecycleEnabled" :proof-approved="proofApproved" :delivery-mode="deliveryMode" @completed="finishLifecycle" @navigate="leaveLifecycle" @consumed="clearLifecycleProof" /><RegisterPage v-else-if="page === '/register'" :api="api" :runtime-enabled="runtimeEnabled" @registered="registered" @navigate="navigate" />
        <DashboardLayout
            v-else-if="user && dashboard"
            :agency-id="dashboard.agency.id"
            :agency-name="dashboard.agency.name"
            :agency-logo="dashboard.agency.logo_url"
            :roles="dashboard.roles || []"
            :user-label="dashboard.user.name"
            :capabilities="dashboard.capabilities || []"
            :current-path="page"
            :can-go-back="!!fallback || workspaceHistory.hasPrevious(dashboard.agency.id)"
            @back="back"
            :title="pageTitle"
            :hide-page-heading="Boolean(activeGalleryId) && (!dashboard.tenant || dashboard.tenant.status === 'ready')"
            :interactive="true"
            :working="busy"
            @navigate="safeNavigate"
            @logout="logout"
        >
            <TenantAvailability v-if="dashboard.tenant && dashboard.tenant.status !== 'ready'" :tenant="dashboard.tenant" :busy="checking" @refresh="session.restore(page)"/>
            <DashboardPage :api="api" :agency="dashboard.agency" :bookings-enabled="dashboard.bookings_enabled === true" :clients-enabled="dashboard.clients_enabled === true" :payments-enabled="dashboard.payments_enabled === true"
                v-else-if="page === '/dashboard'"
                :preview="false"
                :roles="dashboard.roles"
                :user-name="dashboard.user.name"
                :timezone="dashboard.agency.timezone || 'UTC'"
                :onboarding="dashboard.onboarding"
                :capabilities="dashboard.capabilities || []"
                :working="busy"
                @navigate="safeNavigate"
            />
            <TasksWorkspace v-else-if="/^\/tasks(?:\/|\?|$)/.test(page)" :key="dashboard.agency.id" :page="page" :api="api" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" :enabled="dashboard.tasks_enabled === true" @navigate="safeNavigate" @dirty="dirty = $event" />
            <CashBookWorkspace v-else-if="/^\/cashbook(?:\?|$)/.test(page)" :key="dashboard.agency.id" :api="api" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" :enabled="dashboard.cashbook_enabled === true" @dirty="dirty = $event" />
            <PaymentsWorkspace v-else-if="/^\/payments(?:\/|\?|$)/.test(page)" :key="dashboard.agency.id" :page="page" :api="api" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" :enabled="dashboard.payments_enabled === true" @navigate="safeNavigate" @dirty="dirty = $event" />
            <EventsWorkspace :page="page" @navigate="safeNavigate" v-else-if="eventsPath" :key="dashboard.agency.id" :api="api" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" :enabled="dashboard.bookings_enabled === true" @dirty="dirty = $event" />
            <QuotationsWorkspace :enabled="dashboard.quotations_enabled !== false" v-else-if="quotationsPath" :key="dashboard.agency.id" :api="api" :page="page" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" :pdf-import-enabled="pdfImportEnabled" @navigate="safeNavigate" @dirty="dirty = $event" />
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
                :api="api" :page="page" :agency="dashboard.agency" :capabilities="dashboard.capabilities || []" :storage-api="storageApi"
                :enabled="settingsEnabled" :attendance-preferences="attendancePreferences"
                @navigate="safeNavigate" @dirty="dirty = $event" @refresh="refreshWorkspace"
            />
            <GalleryListPage
                v-else-if="page === '/galleries' || page === '/galleries/create'"
                :key="dashboard.agency.id"
                :gallery-api="galleryApi"
                :api="api" :agency="dashboard.agency" :event-links-enabled="dashboard.gallery_local_uploads_enabled === true && dashboard.bookings_enabled === true"
                :page="page"
                :capabilities="dashboard.capabilities || []"
                @navigate="safeNavigate"
                @expired="session.restore(page)"
            />
            <GalleryDetailPage
                v-else-if="activeGalleryId"
                :key="dashboard.agency.id + ':' + (dashboard.tenant?.generation ?? '') + ':' + activeGalleryId"
                :gallery-api="galleryApi"
                :api="api" :agency="dashboard.agency" :event-links-enabled="dashboard.gallery_local_uploads_enabled === true && dashboard.bookings_enabled === true"
                :storage-api="storageApi"
                :gallery-id="activeGalleryId"
                :capabilities="dashboard.capabilities || []"
                @navigate="safeNavigate"
                @expired="session.restore(page)"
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
