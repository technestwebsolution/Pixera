<script setup>
import { computed, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import AttendanceTable from '../components/AttendanceTable.vue';
import WorkforceStatus from '../components/WorkforceStatus.vue';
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
                <input :value="month" type="month" aria-label="Attendance month" min="1900-01" max="2199-12" @change="month = $event.target.value || month">
                <UiButton variant="secondary" disabled>Excel export</UiButton>
            </div>
        </div>
        <p class="workforce-muted">Overtime rules and native Excel export are pending.</p>
        <WorkforceStatus :loading="loading" :error="error" />
        <template v-if="data">
            <p>{{ data.people_total }} people · {{ data.recorded_days }} recorded days</p>
            <div class="workforce-scroll" tabindex="0" aria-label="Monthly attendance">
                <table class="workforce-table workforce-grid">
                    <thead><tr><th scope="col">Person</th><th v-for="day in dates" :key="day" scope="col">
                        <button class="workforce-day" :aria-label="formatDate(day)" :aria-pressed="selected === day" @click="selected = day">{{ Number(day.slice(-2)) }}</button>
                    </th><th scope="col">Days attended</th><th scope="col">Overtime</th></tr></thead>
                    <tbody><tr v-for="person in grid" :key="person.id"><th scope="row">{{ person.name }}</th>
                        <td v-for="day in dates" :key="day">
                            <span v-if="person.dates.has(day)" class="workforce-status" :data-status="person.dates.get(day).checked_out_at ? 'complete' : 'open'">{{ person.dates.get(day).checked_out_at ? 'In & out' : 'Open' }}</span>
                            <span v-else :title="unavailableStatus(person, day)">{{ unavailableStatus(person, day) }}</span>
                        </td><td>{{ person.dates.size }}</td><td>—</td></tr></tbody>
                </table>
            </div>
            <div v-if="data.people_last_page > 1" class="workforce-controls">
                <UiButton variant="secondary" :disabled="page === 1" @click="page--">Previous people</UiButton>
                <UiButton variant="secondary" :disabled="page >= data.people_last_page" @click="page++">Next people</UiButton>
            </div>
            <ul class="workforce-legend" aria-label="Attendance status legend">
                <li class="workforce-status" data-status="complete">In & out</li><li class="workforce-status" data-status="open">Not out yet</li>
                <li class="workforce-status">No record</li><li class="workforce-status">Venue pending</li>
            </ul>
        </template>
    </UiCard>
    <div v-if="data" class="workforce-split">
        <UiCard><h3>Day by day</h3><p>{{ data.rows.length }} check-ins for the displayed people</p>
            <div class="workforce-list">
                <button v-for="[date, records] in days" :key="date" class="workforce-date-card" :aria-pressed="selected === date" @click="selected = date">
                    {{ formatDate(date) }} <span>{{ records.length }} checked in</span>
                </button>
            </div>
        </UiCard>
        <UiCard><h3>{{ formatDate(selected) }}</h3><p>{{ days.get(selected)?.length || 0 }} checked in</p>
            <AttendanceTable :rows="days.get(selected) || []" :timezone="data.timezone" month />
        </UiCard>
    </div>
</template>
