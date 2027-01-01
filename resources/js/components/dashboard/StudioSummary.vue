<script setup>
import { ref } from 'vue';
import PeriodFilter from './PeriodFilter.vue';
import StatisticCard from './StatisticCard.vue';
import { summaryMetrics } from '../../features/dashboard/dashboardPresentation.js';
import UiSectionHeader from '../ui/UiSectionHeader.vue';

defineProps({
    values: { type: Object, default: () => ({}) },
    states: { type: Object, default: () => ({}) },
    destinations: { type: Object, default: () => ({ pending: '/payments/pending' }) },
});
const emit=defineEmits(['period','navigate']);
const period = ref('Monthly');
</script>
<template>
    <section class="studio-summary" aria-labelledby="studio-summary-heading">
        <UiSectionHeader eyebrow="THE BIG PICTURE" title="Studio Summary" heading-id="studio-summary-heading">
            <template #actions>
            <PeriodFilter v-model="period" @update:model-value="emit('period',$event)"/>
            </template>
        </UiSectionHeader>
        <div class="studio-statistics-grid">
            <StatisticCard
                v-for="metric in summaryMetrics"
                :key="metric.key"
                :value="values[metric.key]" :state="states[metric.key] || (values[metric.key] != null ? 'ready' : 'unavailable')" :title="metric.title"
                :icon="metric.icon" :destination="destinations[metric.key] || null" @navigate="emit('navigate',$event)"
                :message="'Unavailable for this studio or permission'"
                :period="metric.key === 'clients' ? 'All time' : period"
            />
        </div>
        <p class="studio-section-note">Shoot counts reflect the selected studio-local period. Total Clients includes all studio client records. Total Revenue means net client collections in the selected period. Total Pending Amount is the outstanding obligation balance as of today, including prior periods. Currencies are shown separately.</p>
    </section>
</template>
