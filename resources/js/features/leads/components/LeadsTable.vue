<script setup>
import UiDataTable from '../../../components/ui/UiDataTable.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';
import { amount, label, followStatus } from '../format.js';
defineProps({ rows: Array, today: String });
defineEmits(['open', 'stage']);
</script>

<template>
    <UiDataTable label="Leads">
        <thead><tr><th scope="col">Lead</th><th scope="col">Contact</th><th scope="col">Event</th><th scope="col">Event date</th><th scope="col">Estimated value</th><th scope="col">Source</th><th scope="col">Stage</th><th scope="col">Assigned member</th><th scope="col">Next follow-up</th><th scope="col">Actions</th></tr></thead>
        <tbody><tr v-for="lead in rows" :key="lead.id">
            <th scope="row"><UiButton variant="ghost" class="lead-title" @click="$emit('open', lead)">{{ lead.name }}</UiButton></th>
            <td><p>{{ lead.phone || '—' }}</p><p>{{ lead.email || '—' }}</p></td><td>{{ lead.event_name || '—' }}</td><td>{{ lead.event_date || '—' }}</td>
            <td>{{ amount(lead.estimated_value, lead.currency) }}</td><td>{{ lead.source_name || '—' }}</td><td>{{ label(lead.stage) }}</td>
            <td>{{ lead.assigned_name || 'Unassigned' }}</td>
            <td>{{ lead.follow_date || '—' }} <UiStatusBadge v-if="lead.follow_date" :tone="lead.follow_date < today ? 'warning' : 'neutral'">{{ followStatus(lead.follow_date, today) }}</UiStatusBadge></td>
            <td><UiButton variant="secondary" @click="$emit('open', lead)">View / actions</UiButton></td>
        </tr></tbody>
    </UiDataTable>
</template>
