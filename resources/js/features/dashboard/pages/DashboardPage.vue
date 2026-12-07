<script setup>
import { ref, computed } from 'vue';
import { onboardingSteps, onboardingProgress } from '../dashboardPresentation.js';
import DashboardGreeting from '../../../components/dashboard/DashboardGreeting.vue';
import GettingStartedCard from '../../../components/dashboard/GettingStartedCard.vue';
import StudioSummary from '../../../components/dashboard/StudioSummary.vue';
import TodayShoots from '../../../components/dashboard/TodayShoots.vue';
import QuickActions from '../../../components/dashboard/QuickActions.vue';
import UiButton from '../../../components/ui/UiButton.vue';

const props = defineProps({
    preview: { type: Boolean, default: true },
    userName: String,
    timezone: { type: String, default: 'UTC' },
    onboarding: { type: Object, default: () => ({ studio_created: false }) },
    capabilities: { type: Array, default: () => [] },
    working: Boolean,
    roles: { type: Array, default: () => [] },
});
defineEmits(['navigate']);

let initialHidden = false;
try {
    initialHidden = localStorage.getItem('pixera.ui.checklist.hidden') === 'true';
} catch { /* Appearance only. */ }

const hidden = ref(initialHidden);
const setupProgress = computed(() => props.preview
    ? null
    : onboardingProgress(onboardingSteps(props.onboarding.studio_created === true)).percent,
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
        <GettingStartedCard v-else :studio-created="!preview&&onboarding.studio_created===true" @hide="toggleChecklist"/>
        <StudioSummary/>
        <div class="studio-dashboard-bottom">
            <TodayShoots/>
            <QuickActions :capabilities="preview?[]:capabilities" :working="working" @navigate="$emit('navigate',$event)"/>
        </div>
    </div>
</template>
