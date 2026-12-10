<script setup>
import { computed } from 'vue';
import UiCard from '../ui/UiCard.vue';
import AppIcon from '../ui/AppIcon.vue';
import OnboardingStep from './OnboardingStep.vue';
import UiSectionHeader from '../ui/UiSectionHeader.vue';
import UiButton from '../ui/UiButton.vue';
import { onboardingSteps, onboardingProgress } from '../../features/dashboard/dashboardPresentation.js';

const props = defineProps({ studioCreated: Boolean, capabilities: { type: Array, default: () => [] }, bookingsEnabled: Boolean });
defineEmits(['hide', 'navigate']);
const steps = computed(() => onboardingSteps(props.studioCreated, props.capabilities, props.bookingsEnabled));
const progress = computed(() => onboardingProgress(steps.value));
</script>
<template>
    <UiCard class="studio-card studio-getting-started">
        <UiSectionHeader eyebrow="LET'S MAKE IT YOURS" title="Getting Started" description="A few steps towards your next beautiful delivery.">
            <template #actions>
            <UiButton variant="ghost" @click="$emit('hide')">Hide checklist<AppIcon name="close"/></UiButton>
            </template>
        </UiSectionHeader>
        <div class="studio-setup-progress">
            <span>{{progress.completed}} of {{progress.total}} steps completed</span>
            <span>{{progress.percent}}%</span>
            <progress :value="progress.completed" :max="progress.total" aria-label="Studio setup progress">{{progress.percent}}%</progress>
        </div>
        <ol class="studio-onboarding-list">
            <OnboardingStep v-for="(step,index) in steps" :key="step.key" :step="step" :index="index" @action="$emit('navigate',step.path)"/>
        </ol>
    </UiCard>
</template>
