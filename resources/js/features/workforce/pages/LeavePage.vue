<script setup>
import { computed, reactive, ref } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import WorkforceStatus from '../components/WorkforceStatus.vue';
import { useWorkforcePage } from '../useWorkforceRequest.js';
import { formatDate } from '../routes.js';

const props = defineProps({ agency: Object, api: Object });
const page = ref(1);
const typePage = ref(1);
const form = reactive({ from_date: '', to_date: '', leave_type_id: '', reason: '' });
const confirmation = ref(null);
const { data, fields, error, loading, saving, save, request } = useWorkforcePage(props,
    () => 'leave?' + new URLSearchParams({ page: page.value, type_page: typePage.value }));
const complete = computed(() => form.from_date && form.to_date >= form.from_date && form.leave_type_id && form.reason.trim());
function send() {
    if (!complete.value) return;
    return save(() => request('leave', 'POST', { ...form }), () => {
        Object.assign(form, { from_date: '', to_date: '', leave_type_id: '', reason: '' });
    });
}
function decide() {
    const { row, status } = confirmation.value;
    return save(() => request('leave/' + row.id, 'PATCH', { status, expected_revision: row.revision }),
        () => { confirmation.value = null; });
}
</script>

<template>
    <WorkforceStatus :loading="loading" :error="error" />
    <div v-if="data" class="workforce-split">
        <UiCard>
            <div class="workforce-toolbar"><h3>Requests</h3><span>{{ data.requests.total }}</span></div>
            <p v-if="!data.requests.data.length" class="workforce-muted">No leave requests.</p>
            <ul class="workforce-list">
                <li v-for="row in data.requests.data" :key="row.id">
                    <div class="workforce-toolbar"><strong>{{ row.name }} · {{ row.leave_type }}</strong><span class="workforce-status" :data-status="row.status">{{ row.status }}</span></div>
                    <p>{{ formatDate(row.from_date) }} – {{ formatDate(row.to_date) }}</p>
                    <p class="workforce-muted">{{ row.reason }}</p>
                    <div v-if="row.status === 'pending'" class="workforce-controls">
                        <UiButton v-if="row.own" variant="secondary" @click="confirmation = { row, status: 'cancelled' }">Cancel request</UiButton>
                        <template v-else-if="data.can_decide">
                            <UiButton @click="confirmation = { row, status: 'approved' }">Approve</UiButton>
                            <UiButton variant="secondary" @click="confirmation = { row, status: 'rejected' }">Reject</UiButton>
                        </template>
                    </div>
                </li>
            </ul>
            <div v-if="data.requests.last_page > 1" class="workforce-controls">
                <UiButton variant="secondary" :disabled="page === 1" @click="page--">Previous</UiButton>
                <UiButton variant="secondary" :disabled="page >= data.requests.last_page" @click="page++">Next</UiButton>
            </div>
        </UiCard>
        <UiCard><h3>Ask for leave</h3>
            <p v-if="!data.types_available || !data.types?.total" class="workforce-muted">Active leave types from Settings are required to send a request.</p>
            <form v-else class="workforce-form" @submit.prevent="send">
                <TextInput id="leave-from" v-model="form.from_date" label="From date" type="date" required :error="fields.from_date?.[0]" />
                <TextInput id="leave-to" v-model="form.to_date" label="To date" type="date" required :error="fields.to_date?.[0]" />
                <UiSelect id="leave-type" v-model="form.leave_type_id" label="Leave type" :error="fields.leave_type_id?.[0]">
                    <option value="">Select a leave type</option><option v-for="type in data.types.data" :key="type.id" :value="type.id">{{ type.name }}</option>
                </UiSelect>
                <div v-if="data.types.last_page > 1" class="workforce-controls">
                    <UiButton variant="secondary" :disabled="typePage === 1" @click="typePage--; form.leave_type_id = ''">Previous types</UiButton>
                    <UiButton variant="secondary" :disabled="typePage >= data.types.last_page" @click="typePage++; form.leave_type_id = ''">More types</UiButton>
                </div>
                <label for="leave-reason">Reason</label><textarea id="leave-reason" v-model="form.reason" maxlength="1000" required />
                <p v-if="fields.reason" role="alert">{{ fields.reason[0] }}</p>
                <UiButton type="submit" :disabled="!complete" :loading="saving">Send</UiButton>
            </form>
        </UiCard>
    </div>
    <ConfirmDialog :open="!!confirmation" :working="saving" :message="'Mark this leave request as ' + confirmation?.status + '?'"
        @confirm="decide" @cancel="confirmation = null" />
</template>
