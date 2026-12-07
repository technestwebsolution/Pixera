<script setup>
import { ref } from 'vue';
import PeriodFilter from './PeriodFilter.vue';
import StatisticCard from './StatisticCard.vue';
import { summaryMetrics } from '../../features/dashboard/dashboardPresentation.js';

const period = ref('Monthly');
</script>
<template>
    <section class="studio-summary" aria-labelledby="studio-summary-heading">
        <header class="studio-section-header">
            <div>
                <p class="studio-eyebrow">THE BIG PICTURE</p>
                <h2 id="studio-summary-heading">Studio Summary</h2>
            </div>
            <PeriodFilter v-model="period"/>
        </header>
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
