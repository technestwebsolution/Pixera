<script setup>
import { ref } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import AttendanceTable from '../components/AttendanceTable.vue';
import { useWorkforcePage } from '../useWorkforceRequest.js';
import { formatDate } from '../routes.js';

const props = defineProps({ agency: Object, api: Object, capabilities: Array });
const emit = defineEmits(['navigate']);
const { data, error, loading, saving, save, request } = useWorkforcePage(props, () => 'attendance/today');
const confirming = ref(false);
let pendingId;
function clock() {
    const open = data.value.open_session;
    pendingId ??= crypto.randomUUID();
    return save(() => request('attendance/' + (open ? 'out' : 'in'), 'POST', { session: open || pendingId }), () => {
        confirming.value = false;
        pendingId = null;
    });
}
</script>

<template>
    <UiRequestState :loading="loading" :error="error" />
    <template v-if="data">
        <UiCard>
            <div class="workforce-toolbar">
                <div class="workforce-today">
                    <time class="workforce-date-tile" :datetime="data.date" aria-hidden="true">
                        <strong>{{ Number(data.date.slice(-2)) }}</strong>{{ formatDate(data.date, { month: 'short' }) }}
                    </time>
                    <div><h3>Today</h3><p>{{ formatDate(data.date, { weekday: 'long', month: 'long', day: 'numeric' }) }}</p></div>
                </div>
                <UiButton :disabled="!data.can_record || (!data.office_location && !data.open_session)" @click="confirming = true">
                    {{ data.open_session ? 'Check out' : 'Check in' }}
                </UiButton>
            </div>
            <dl class="workforce-facts">
                <div><dt>Shift</dt><dd>{{ data.shift_start && data.shift_end ? data.shift_start.slice(0, 5) + ' – ' + data.shift_end.slice(0, 5) : 'Configuration pending' }}</dd></div>
                <div><dt>Office</dt><dd>{{ data.office_location || 'Location pending' }}</dd></div>
                <div><dt>People recorded</dt><dd>{{ data.recorded_count }}</dd></div>
                <div><dt>On leave</dt><dd>{{ data.on_leave_count }}</dd></div>
                <div><dt>Late / not in yet</dt><dd>Policy pending</dd></div>
            </dl>
            <a v-if="!data.office_location && capabilities.includes('agency.settings.view')" href="/settings/agency" @click.exact.prevent="emit('navigate', '/settings/agency')">Open Agency Settings</a>
        </UiCard>
        <UiCard><h3>Attendance records</h3><AttendanceTable :rows="data.rows" :timezone="data.timezone" /></UiCard>
    </template>
    <ConfirmDialog :open="confirming" :working="saving"
        :message="data?.open_session ? 'Record your check-out now?' : 'Record your check-in at the configured office? The location will be marked unverified.'"
        @confirm="clock" @cancel="confirming = false" />
</template>
