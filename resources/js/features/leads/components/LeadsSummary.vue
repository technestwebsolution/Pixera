<script setup>
import UiCard from '../../../components/ui/UiCard.vue';
import { label, minorAmount } from '../format.js';
defineProps({ summary: Object });
</script>

<template>
    <div v-if="summary" class="leads-summary">
        <UiCard><h3>Total pipeline value</h3><strong v-for="item in summary.pipeline" :key="item.currency">{{ minorAmount(item.total_minor, item.currency) }}</strong><strong v-if="!summary.pipeline.length">—</strong><p>Estimated potential business</p></UiCard>
        <UiCard><h3>Open leads</h3><strong>{{ summary.open_count }}</strong></UiCard>
        <UiCard><h3>Follow-ups due today</h3><strong>{{ summary.due_today }}</strong></UiCard>
        <UiCard><h3>Won this month</h3><strong>{{ summary.won_month }}</strong></UiCard>
    </div>
    <details v-if="summary?.stages.length" class="leads-stage-summary"><summary>Stage breakdown</summary>
        <p v-for="(item, index) in summary.stages" :key="index">{{ label(item.stage) }} · {{ item.count }} leads · {{ minorAmount(item.total_minor, item.currency) }}</p>
    </details>
</template>
