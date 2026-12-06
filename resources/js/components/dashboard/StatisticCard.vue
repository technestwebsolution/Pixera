<script setup>
import { computed } from 'vue';
import UiCard from '../ui/UiCard.vue';
import AppIcon from '../ui/AppIcon.vue';
import LoadingIndicator from '../ui/LoadingIndicator.vue';
import { displayStatistic } from '../../features/dashboard/dashboardPresentation.js';

const props = defineProps({
    title: String,
    icon: String,
    period: String,
    value: { type: [String, Number], default: null },
    state: { type: String, default: 'unavailable' },
    message: { type: String, default: 'Coming Soon' },
});
const statusMessage = computed(() => {
    if (props.state === 'error') return 'Unable to load this summary.';
    if (props.state === 'unavailable') return props.message;
    return props.state === 'loading' ? 'Loading…' : 'Selected period total';
});
</script>
<template>
    <UiCard class="studio-card studio-statistic" :aria-busy="state==='loading'||undefined">
        <div class="studio-statistic-top">
            <span class="studio-metric-icon">
                <AppIcon :name="icon"/>
            </span>
            <span class="studio-period-label">{{period}}</span>
        </div>
        <h3>{{title}}</h3>
        <div v-if="state==='loading'" class="studio-statistic-skeleton" role="status">
            <LoadingIndicator/>
            <span class="sr-only">Loading {{title}}</span>
        </div>
        <p v-else class="studio-statistic-value">{{state==='ready'?displayStatistic(value):'—'}}</p>
        <p class="studio-statistic-status" :role="state==='error'?'alert':undefined">{{ statusMessage }}</p>
    </UiCard>
</template>
