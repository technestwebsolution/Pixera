<script setup>
import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';
import UiPerson from '../../../components/ui/UiPerson.vue';
import UiDataTable from '../../../components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import AttendanceTable from '../components/AttendanceTable.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { addDays, formatDate, localDate } from '../routes.js';
import { useWorkforcePage } from '../useWorkforceRequest.js';

const props = defineProps({ agency: Object, api: Object });
const today = localDate(props.agency.timezone);
const month = ref(today.slice(0, 7));
const selected = ref(today);
const page = ref(1);
const { data, error, loading } = useWorkforcePage(props, () => 'attendance/month?' + new URLSearchParams({ month: month.value, page: page.value }));
const dates = computed(() => {
    const first = month.value + '-01';
    const days = [];
    for (let day = first; day.startsWith(month.value); day = addDays(day, 1)) days.push(day);
    return days;
});
const days = computed(() => Map.groupBy(data.value?.rows || [], row => row.local_date));
const people = computed(() => Map.groupBy(data.value?.rows || [], row => row.membership_id));
const grid = computed(() => [...people.value.values()].map(rows => ({
    name: rows[0].name, id: rows[0].membership_id, dates: new Map(rows.map(row => [row.local_date, row])),
})));
watch(month, () => { page.value = 1; selected.value = month.value === today.slice(0, 7) ? today : month.value + '-01'; });
function unavailableStatus(person, date) {
    if (data.value.holidays.includes(date)) return 'Holiday';
    if (data.value.leave.some(row => row.membership_id === person.id && row.from_date <= date && date <= row.to_date)) return 'On leave';
    return date > today ? 'Future date' : 'No record';
}
</script>

<template>
    <UiCard>
        <div class="workforce-toolbar">
            <h3>{{ formatDate(month + '-01', { month: 'long', year: 'numeric' }) }}</h3>
            <div class="workforce-controls">
                <TextInput id="attendance-month" :model-value="month" type="month" label="Attendance month" min="1900-01" max="2199-12" @update:model-value="value => { if (value) month = value; }" />
                <UiButton variant="secondary" disabled>Excel export</UiButton>
            </div>
        </div>
        <p class="workforce-muted">Overtime rules and native Excel export are pending.</p>
        <UiRequestState :loading="loading" :error="error" />
        <template v-if="data">
            <p>{{ data.people_total }} {{ data.people_total === 1 ? 'person' : 'people' }} · {{ data.recorded_days }} recorded {{ data.recorded_days === 1 ? 'day' : 'days' }}</p>
            <UiDataTable label="Monthly attendance" calendar>
                    <thead><tr><th scope="col">Person</th><th v-for="day in dates" :key="day" scope="col">
                        <UiButton variant="ghost" class="workforce-day" :aria-label="formatDate(day)" :aria-pressed="selected === day" @click="selected = day">{{ Number(day.slice(-2)) }}</UiButton>
                    </th><th scope="col">Days attended</th><th scope="col">Overtime</th></tr></thead>
                    <tbody><tr v-for="person in grid" :key="person.id"><th scope="row"><UiPerson :name="person.name" /></th>
                        <td v-for="day in dates" :key="day">
                            <UiStatusBadge v-if="person.dates.has(day)" :tone="person.dates.get(day).checked_out_at ? 'success' : 'warning'">{{ person.dates.get(day).checked_out_at ? 'In & out' : 'Open' }}</UiStatusBadge>
                            <span v-else :title="unavailableStatus(person, day)">{{ unavailableStatus(person, day) }}</span>
                        </td><td>{{ person.dates.size }}</td><td>—</td></tr></tbody>
                </UiDataTable>
            <div v-if="data.people_last_page > 1" class="workforce-controls">
                <UiButton variant="secondary" :disabled="page === 1" @click="page--">Previous people</UiButton>
                <UiButton variant="secondary" :disabled="page >= data.people_last_page" @click="page++">Next people</UiButton>
            </div>
            <ul class="workforce-legend" aria-label="Attendance status legend">
                <li><UiStatusBadge tone="success">In & out</UiStatusBadge></li><li><UiStatusBadge tone="warning">Not out yet</UiStatusBadge></li>
                <li><UiStatusBadge>No record</UiStatusBadge></li><li><UiStatusBadge>Venue pending</UiStatusBadge></li>
            </ul>
        </template>
    </UiCard>
    <div v-if="data" class="workforce-split">
        <UiCard><h3>Day by day</h3><p>{{ data.rows.length }} check-ins for the displayed people</p>
            <div class="workforce-list">
                <UiButton v-for="[date, records] in days" :key="date" variant="ghost" class="workforce-date-card" :aria-pressed="selected === date" @click="selected = date">
                    {{ formatDate(date) }} <span>{{ records.length }} checked in</span>
                </UiButton>
            </div>
        </UiCard>
        <UiCard><h3>{{ formatDate(selected) }}</h3><p>{{ days.get(selected)?.length || 0 }} checked in</p>
            <AttendanceTable :rows="days.get(selected) || []" :timezone="data.timezone" month />
        </UiCard>
    </div>
</template>
