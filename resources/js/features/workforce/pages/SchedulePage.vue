<script setup>
import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';
import UiPerson from '../../../components/ui/UiPerson.vue';
import UiDataTable from '../../../components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { useWorkforcePage } from '../useWorkforceRequest.js';
import { addDays, formatDate, localDate } from '../routes.js';

const props = defineProps({ agency: Object, api: Object, page: String });
const oneDay = props.page === '/crew/one-day';
const date = ref(localDate(props.agency.timezone));
const page = ref(1);
const step = oneDay ? 1 : 14;
const endpoint = computed(() => 'crew/' + (oneDay ? 'day' : 'schedule') + '?' + new URLSearchParams(oneDay ? { date: date.value } : { date: date.value, page: page.value }));
const { data, error, loading } = useWorkforcePage(props, () => endpoint.value);
const range = computed(() => data.value?.dates || []);
const openSlots = computed(() => data.value?.shoots?.flatMap(shoot =>
    shoot.slots.filter(slot => slot.remaining > 0).map(slot => ({ ...slot, shoot }))) || []);
const slotsByDate = computed(() => new Map(range.value.map(day => [day,openSlots.value.filter(slot => slot.shoot.date <= day && (slot.shoot.end_date||slot.shoot.date) >= day)])));
function move(amount) { page.value = 1; date.value = addDays(date.value, amount); }
function reset() { page.value = 1; date.value = localDate(props.agency.timezone); }
function onLeave(person, date) { return person.leave.some(period => period.from <= date && date <= period.to); }
</script>

<template>
    <UiCard>
        <div class="workforce-toolbar">
            <h3 class="workforce-period">{{ range.length ? formatDate(range[0]) : 'Schedule' }}<template v-if="range.length > 1"> – {{ formatDate(range.at(-1)) }}</template></h3>
            <div class="workforce-controls">
                <UiButton variant="secondary" aria-label="Previous period" @click="move(-step)">‹</UiButton>
                <UiButton v-if="!oneDay" variant="secondary" @click="reset()">Today</UiButton>
                <TextInput v-else id="shoot-date" :model-value="date" type="date" label="Shoot date" min="1900-01-01" max="2199-12-31" @update:model-value="value => { if (value) date = value; }" />
                <UiButton variant="secondary" aria-label="Next period" @click="move(step)">›</UiButton>
            </div>
        </div>
        <UiRequestState :loading="loading" :error="error" />
        <template v-if="data">
            <h3>{{ oneDay ? 'Scheduled shoots' : 'Open slots' }}</h3>
            <EmptyState v-if="!data.bookings_available" title="Bookings unavailable" description="Shoot details and assignment actions will appear when the Bookings integration is ready." icon="calendar" />
            <EmptyState v-else-if="!data.shoots.length" title="No scheduled shoots" :description="oneDay ? 'Nothing on ' + formatDate(range[0]) : 'No shoots in this date range.'" icon="calendar" />
            <template v-else-if="oneDay">
                <ul class="workforce-list"><li v-for="shoot in data.shoots" :key="shoot.id">
                    <strong>{{ shoot.project }} · {{ shoot.event }}</strong>
                    <p>{{ [shoot.start, shoot.end, shoot.venue].filter(Boolean).join(' · ') }}</p>
                    <p v-for="member in shoot.assigned||[]" :key="member.membership_id">{{member.name}} · {{member.role}}</p>
                    <p v-for="slot in shoot.slots" :key="slot.id">{{ slot.role }} · {{ slot.remaining }} open</p>
                </li></ul>
            </template>
            <p v-else-if="!openSlots.length">Every slot in these two weeks has someone.</p>
            <ul v-else class="workforce-list"><li v-for="slot in openSlots" :key="slot.shoot.id + slot.id">
                <strong>{{ slot.shoot.event }} · {{ slot.role }}</strong>
                <p>{{ formatDate(slot.shoot.date) }} · {{ slot.remaining }} open</p>
                <p>{{ [slot.shoot.project, slot.shoot.start, slot.shoot.end, slot.shoot.venue].filter(Boolean).join(' · ') }}</p>
            </li></ul>
        </template>
    </UiCard>
    <UiCard v-if="!oneDay && range.length" class="workforce-calendar-card">
        <h3>Who is where</h3>
        <p>{{ data.roster.total }} active studio {{ data.roster.total === 1 ? 'member' : 'members' }}</p>
        <p class="workforce-muted">Assignments come from authoritative Event shoots. Manage assignments in Events.</p>
        <UiDataTable label="Fourteen-day scheduling calendar" calendar>
                <thead><tr><th scope="col">Person</th><th v-for="day in range" :key="day" scope="col" :data-today="day === data.today">
                    {{ formatDate(day, { weekday: 'short', day: 'numeric', month: 'short' }) }}
                </th></tr></thead>
                <tbody>
                    <tr><th scope="row">Open slots</th><td v-for="day in range" :key="day">{{ data.bookings_available ? (slotsByDate.get(day) || []).reduce((total, slot) => total + slot.remaining, 0) : '—' }}</td></tr>
                    <tr v-for="person in data.roster.data" :key="person.id"><th scope="row"><UiPerson :name="person.name" /></th>
                        <td v-for="day in range" :key="day"><UiStatusBadge v-if="onLeave(person, day)">On leave</UiStatusBadge><template v-else><p v-for="shoot in (data.shoots||[]).filter(s => s.date <= day && (s.end_date||s.date) >= day && (s.assigned||[]).some(a=>a.membership_id===person.id))" :key="shoot.id">{{shoot.event}}</p></template></td>
                    </tr>
                </tbody>
            </UiDataTable>
        <div v-if="data.roster.last_page > 1" class="workforce-controls">
            <UiButton variant="secondary" :disabled="page === 1" @click="page--">Previous people</UiButton>
            <UiButton variant="secondary" :disabled="page >= data.roster.last_page" @click="page++">Next people</UiButton>
        </div>
        <ul class="workforce-legend"  aria-label="Assignment status legend">
            <li><UiStatusBadge tone="success">Confirmed</UiStatusBadge></li><li><UiStatusBadge tone="warning">Freelancer asked</UiStatusBadge></li>
            <li><UiStatusBadge>On leave</UiStatusBadge></li><li><UiStatusBadge>Open slot</UiStatusBadge></li>
        </ul>
    </UiCard>
</template>
