<script setup>
import { attendanceTime, recordedHours } from '../routes.js';
defineProps({ rows: Array, timezone: String, month: Boolean });
</script>

<template>
    <div class="workforce-scroll" tabindex="0" aria-label="Attendance records">
        <table class="workforce-table">
            <thead><tr><th scope="col">Person</th><th v-if="!month" scope="col">Status</th><th scope="col">In</th>
                <th scope="col">Out</th><th v-if="month" scope="col">Hours</th><th v-if="month" scope="col">Overtime</th><th scope="col">Where</th></tr></thead>
            <tbody><tr v-for="row in rows" :key="row.membership_id + row.checked_in_at">
                <th scope="row">{{ row.name }}</th>
                <td v-if="!month"><span class="workforce-status" :data-status="row.checked_out_at ? 'complete' : 'open'">{{ row.checked_out_at ? 'In & out' : 'Checked in' }}</span></td>
                <td>{{ attendanceTime(row.checked_in_at, row.timezone || timezone) }}</td><td>{{ attendanceTime(row.checked_out_at, row.timezone || timezone) }}</td>
                <td v-if="month">{{ recordedHours(row) }}</td><td v-if="month">—</td><td>Office · {{ row.location }} (unverified)</td>
            </tr></tbody>
        </table>
    </div>
    <p v-if="!rows.length" class="workforce-muted">No attendance records for this date.</p>
</template>
