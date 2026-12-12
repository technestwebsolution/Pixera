<script setup>
import UiPerson from '../../../components/ui/UiPerson.vue';
import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import UiDataTable from '../../../components/ui/UiDataTable.vue';
import { attendanceTime, recordedHours } from '../routes.js';
defineProps({ rows: Array, timezone: String, month: Boolean });
</script>

<template>
    <UiDataTable v-if="rows.length" label="Attendance records">
            <thead><tr><th scope="col">Person</th><th v-if="!month" scope="col">Status</th><th scope="col">In</th>
                <th scope="col">Out</th><th v-if="month" scope="col">Hours</th><th v-if="month" scope="col">Overtime</th><th scope="col">Where</th></tr></thead>
            <tbody><tr v-for="row in rows" :key="row.membership_id + row.checked_in_at">
                <th scope="row"><UiPerson :name="row.name" /></th>
                <td v-if="!month"><UiStatusBadge :tone="row.checked_out_at ? 'success' : 'warning'">{{ row.checked_out_at ? 'In & out' : 'Checked in' }}</UiStatusBadge></td>
                <td>{{ attendanceTime(row.checked_in_at, row.timezone || timezone) }}</td><td>{{ attendanceTime(row.checked_out_at, row.timezone || timezone) }}</td>
                <td v-if="month">{{ recordedHours(row) }}</td><td v-if="month">—</td><td>Office · {{ row.location }} (unverified)</td>
            </tr></tbody>
        </UiDataTable>
    <EmptyState v-else title="No attendance records" description="No check-ins were recorded for this date." icon="checklist" />
</template>
