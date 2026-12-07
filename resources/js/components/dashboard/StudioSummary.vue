<script setup>
import { ref } from 'vue';
import PeriodFilter from './PeriodFilter.vue';
import StatisticCard from './StatisticCard.vue';
import { summaryMetrics } from '../../features/dashboard/dashboardPresentation.js';
import UiSectionHeader from '../ui/UiSectionHeader.vue';

const period = ref('Monthly');
</script>
<template>
    <section class="studio-summary" aria-labelledby="studio-summary-heading">
        <UiSectionHeader eyebrow="THE BIG PICTURE" title="Studio Summary" heading-id="studio-summary-heading">
            <template #actions>
            <PeriodFilter v-model="period"/>
            </template>
        </UiSectionHeader>
        <div class="studio-statistics-grid">
            <StatisticCard
                v-for="metric in summaryMetrics"
                :key="metric.key"
                :title="metric.title"
                :icon="metric.icon"
                :period="period"
                state="unavailable"
            />
        </div>
        <p class="studio-section-note">Your shoot, client and financial summaries are coming soon.</p>
    </section>
</template>
