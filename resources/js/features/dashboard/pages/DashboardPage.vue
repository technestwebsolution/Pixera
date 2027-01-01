<script setup>
import { ref, computed } from 'vue';
import { onboardingSteps, onboardingProgress } from '../dashboardPresentation.js';
import { useDashboardSummary } from '../useDashboardSummary.js';
import DashboardGreeting from '../../../components/dashboard/DashboardGreeting.vue';
import GettingStartedCard from '../../../components/dashboard/GettingStartedCard.vue';
import StudioSummary from '../../../components/dashboard/StudioSummary.vue';
import TodayShoots from '../../../components/dashboard/TodayShoots.vue';
import QuickActions from '../../../components/dashboard/QuickActions.vue';
import UiButton from '../../../components/ui/UiButton.vue';

const props = defineProps({
    api: Object, agency: Object, bookingsEnabled: Boolean, clientsEnabled: Boolean, paymentsEnabled: Boolean,
    preview: { type: Boolean, default: true },
    userName: String,
    timezone: { type: String, default: 'UTC' },
    onboarding: { type: Object, default: () => ({ studio_created: false }) },
    capabilities: { type: Array, default: () => [] },
    working: Boolean,
    roles: { type: Array, default: () => [] },
});
defineEmits(['navigate']);

const { values, states, today, todayState, loadPeriod } = useDashboardSummary(props);
const canViewEvents = computed(() => !props.preview && props.bookingsEnabled && props.capabilities.includes('projects.view'));
const canCreateEvents = computed(() => canViewEvents.value && props.capabilities.includes('projects.create'));
const summaryDestinations = computed(() => ({
    shoots: canViewEvents.value ? '/events' : null,
    clients: !props.preview && props.clientsEnabled && props.capabilities.includes('clients.view') ? '/clients' : null,
    revenue: !props.preview && props.paymentsEnabled && props.capabilities.includes('payments.view') ? '/payments/all' : null,
    pending: !props.preview && props.paymentsEnabled && props.capabilities.includes('payments.view') ? '/payments/pending' : '/payments/pending',
}));
let initialHidden = false;
try {
    initialHidden = localStorage.getItem('pixera.ui.checklist.hidden') === 'true';
} catch { /* Appearance only. */ }

const hidden = ref(initialHidden);
const setupProgress = computed(() => props.preview
    ? null
    : onboardingProgress(onboardingSteps(props.onboarding.studio_created === true, props.capabilities, props.bookingsEnabled)).percent,
);

function toggleChecklist() {
    hidden.value = !hidden.value;
    try {
        localStorage.setItem('pixera.ui.checklist.hidden', String(hidden.value));
    } catch { /* Appearance only. */ }
}
</script>
<template>
    <div class="studio-dashboard">
        <DashboardGreeting :name="userName" :timezone="timezone" :setup-progress="setupProgress"/>
        <UiButton v-if="hidden" variant="ghost" @click="toggleChecklist">Show Getting Started checklist</UiButton>
        <GettingStartedCard v-else :studio-created="!preview&&onboarding.studio_created===true" :capabilities="preview?[]:capabilities" :bookings-enabled="!preview&&bookingsEnabled" @hide="toggleChecklist" @navigate="$emit('navigate',$event)"/>
        <StudioSummary :values="values" :states="states" :destinations="summaryDestinations" @period="loadPeriod" @navigate="$emit('navigate',$event)"/>
        <div class="studio-dashboard-bottom">
            <TodayShoots :shoots="today" :state="todayState" :can-view="canViewEvents" :can-create="canCreateEvents" @navigate="$emit('navigate',$event)"/>
            <QuickActions :capabilities="preview?[]:capabilities" :bookings-enabled="!preview&&bookingsEnabled" :clients-enabled="!preview&&clientsEnabled" :working="working" @navigate="$emit('navigate',$event)"/>
        </div>
    </div>
</template>
