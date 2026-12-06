<script setup>
import { computed } from 'vue';
import UiCard from '../ui/UiCard.vue';
import AppIcon from '../ui/AppIcon.vue';
import OnboardingStep from './OnboardingStep.vue';
import { onboardingSteps, onboardingProgress } from '../../features/dashboard/dashboardPresentation.js';

const props = defineProps({ studioCreated: Boolean });
defineEmits(['hide']);
const steps = computed(() => onboardingSteps(props.studioCreated));
const progress = computed(() => onboardingProgress(steps.value));
</script>
<template>
    <UiCard class="studio-card studio-getting-started">
        <header class="studio-section-header">
            <div>
                <p class="studio-eyebrow">LET'S MAKE IT YOURS</p>
                <h2>Getting Started</h2>
                <p>A few steps towards your next beautiful delivery.</p>
            </div>
            <button type="button" class="studio-text-button" @click="$emit('hide')">Hide checklist<AppIcon name="close"/></button>
        </header>
        <div class="studio-setup-progress">
            <span>{{progress.completed}} of {{progress.total}} steps completed</span>
            <span>{{progress.percent}}%</span>
            <progress :value="progress.completed" :max="progress.total" aria-label="Studio setup progress">{{progress.percent}}%</progress>
        </div>
        <ol class="studio-onboarding-list">
            <OnboardingStep v-for="(step,index) in steps" :key="step.key" :step="step" :index="index"/>
        </ol>
    </UiCard>
</template>
