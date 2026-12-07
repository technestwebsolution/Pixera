<script setup>
import UiButton from '../../../components/ui/UiButton.vue';
import UiPerson from '../../../components/ui/UiPerson.vue';
import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';
import { amount, followStatus } from '../format.js';
defineProps({ lead: Object, today: String, canChange: Boolean });
defineEmits(['open', 'stage']);
</script>

<template>
    <article class="lead-card">
        <UiButton variant="ghost" class="lead-title" @click="$emit('open', lead)">{{ lead.name }}</UiButton>
        <p>{{ lead.event_name || 'Event not specified' }}<span v-if="lead.event_date"> · {{ lead.event_date }}</span></p>
        <strong>{{ amount(lead.estimated_value, lead.currency) }}</strong>
        <p>{{ lead.source_name || 'Source not specified' }}</p>
        <UiPerson v-if="lead.assigned_name" :name="lead.assigned_name" /><p v-else>Unassigned</p>
        <div><UiStatusBadge :tone="lead.follow_date && lead.follow_date < today ? 'warning' : 'neutral'">{{ followStatus(lead.follow_date, today) }}</UiStatusBadge> {{ lead.follow_date }}</div>
        <UiButton v-if="canChange" variant="secondary" @click="$emit('stage', lead)">Change stage</UiButton>
    </article>
</template>
