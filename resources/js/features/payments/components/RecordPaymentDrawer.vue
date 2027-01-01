<script setup>
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import { amountInput } from '../../../services/amountInput.js';
import { localDate } from '../../../services/studioDate.js';
import UiDrawer from '../../../components/ui/UiDrawer.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import FinancialEventPicker from './FinancialEventPicker.vue';
import ClientPicker from '../../clients/components/ClientPicker.vue';
import { leadRequestKey } from '../../leads/format.js';
import { quotationMoney } from '../../quotations/pricing.js';
import { paymentMethods } from '../paymentsPresentation.js';
const props = defineProps({
    open: Boolean,
    eventId: String,
    clientId: String,
    api: Object,
    agency: Object,
    capabilities: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'saved', 'dirty']);
const event = ref(''),
    client = ref({}),
    account = ref(null),
    amount = ref(''),
    date = ref(''),
    method = ref('cash'),
    reference = ref(''),
    notes = ref(''),
    generate = ref(false),
    proof = ref(null),
    allocations = ref({}),
    error = ref(''),
    fields = ref({}),
    saving = ref(false),
    loading = ref(false),
    posted = ref(null);
let key,
    epoch = 0,
    disposed = false;
const can = (permission) => props.capabilities.includes('payments.' + permission);
const canChooseClient = computed(() => props.capabilities.includes('clients.view'));
const ready = computed(() => {
    const obligation = account.value?.obligation;
    return (
        can('record') &&
        !loading.value &&
        obligation?.event_id === event.value &&
        obligation?.client_id === client.value.client_id &&
        Number(obligation.pending_minor) > 0
    );
});

async function selectEvent(id) {
    const ticket = ++epoch;
    event.value = id;
    account.value = null;
    allocations.value = {};
    fields.value = {};
    error.value = '';
    loading.value = !!id;
    if (!id) return;
    const clientId = canChooseClient.value || props.eventId ? client.value.client_id : null;
    try {
        const response = await props.api.paymentsRequest('events/' + id, 'GET', undefined, props.agency.id);
        if (ticket !== epoch || disposed) return;
        const obligation = response.data.obligation;
        if (obligation && clientId && clientId !== obligation.client_id) {
            fields.value = { event_id: ['Select an Event belonging to this client.'] };
            return;
        }
        account.value = response.data;
        if (obligation) client.value = { client_id: obligation.client_id };
    } catch (e) {
        if (ticket === epoch && !disposed) error.value = e.message;
    } finally {
        if (ticket === epoch) loading.value = false;
    }
}

watch(
    () => props.open,
    (open) => {
        if (!open) {
            epoch++;
            return;
        }
        key = leadRequestKey();
        posted.value = null;
        amount.value = reference.value = notes.value = '';
        proof.value = null;
        method.value = 'cash';
        generate.value = can('receipts');
        date.value = localDate(props.agency.timezone);
        client.value = { client_id: props.clientId || '' };
        emit('dirty', false);
        void selectEvent(props.eventId || '');
    },
    { immediate: true },
);

function selectClient(value) {
    client.value = value;
    void selectEvent('');
}
function close() {
    if (saving.value) return;
    if (amount.value && !posted.value && !window.confirm('Discard this unposted payment?')) return;
    emit('dirty', false);
    if (posted.value) emit('saved');
    emit('close');
}
const applied = computed(() =>
    Object.entries(allocations.value)
        .filter(([, value]) => value)
        .map(([milestone_id, value]) => ({ milestone_id, amount: amountInput(value) })),
);
function allocationError(id) {
    const index = applied.value.findIndex((row) => row.milestone_id === id);
    return fields.value['allocations.' + index + '.amount']?.[0];
}
async function uploadProof() {
    if (!proof.value || !posted.value) return;
    const form = new FormData();
    form.append('file', proof.value);
    await props.api.paymentsRequest(posted.value + '/proof', 'POST', form, props.agency.id);
}
async function save() {
    if (saving.value || !ready.value) return;
    saving.value = true;
    error.value = '';
    fields.value = {};
    try {
        if (!posted.value) {
            const response = await props.api.paymentsRequest(
                '',
                'POST',
                {
                    client_id: account.value.obligation.client_id,
                    event_id: event.value,
                    amount: amountInput(amount.value),
                    payment_date: date.value,
                    method: method.value,
                    transaction_reference: reference.value || null,
                    notes: notes.value || null,
                    generate_receipt: generate.value,
                    request_key: key,
                    allocations: applied.value,
                },
                props.agency.id,
            );
            if (disposed) return;
            posted.value = response.data.payment.id;
            emit('dirty', false);
        }
        await uploadProof();
        emit('saved');
        emit('close');
    } catch (e) {
        if (!disposed) {
            error.value = (posted.value ? 'Payment is posted. Only its proof needs retrying. ' : '') + e.message;
            fields.value = e.fields || {};
        }
    } finally {
        saving.value = false;
    }
}
onBeforeUnmount(() => {
    disposed = true;
    epoch++;
});
</script>
<template>
    <UiDrawer :open="open" title="Record Payment" :busy="saving" @close="close">
        <UiRequestState :loading="loading" :error="error" />
        <form id="record-payment-form" class="settings-form" @submit.prevent="save" @input="!posted && emit('dirty', true)">
            <fieldset class="settings-form" v-if="open" :disabled="saving || !!posted">
                <legend>Client and Event</legend>
                <ClientPicker
                    :error="fields.client_id?.[0]"
                    required
                    v-if="canChooseClient && !eventId"
                    :api="api"
                    :agency="agency.id"
                    :model-value="client"
                    :can-create="false"
                    context-message="Choose the client whose confirmed Event received this payment."
                    @update:model-value="selectClient"
                />
                <FinancialEventPicker
                    v-if="!eventId"
                    :model-value="event"
                    @update:model-value="selectEvent"
                    :field-error="fields.event_id?.[0]"
                    :api="api"
                    :agency="agency"
                    :client-id="canChooseClient ? client.client_id : undefined"
                    :disabled="canChooseClient && !client.client_id"
                    pending
                />
                <p v-else>Event: {{ account?.obligation?.event_title || 'Selected Event' }}</p>
                <p v-if="account?.obligation && !ready" role="status">
                    This Event has no outstanding balance. Choose another unpaid Event.
                </p>
                <template v-if="ready">
                    <p>Client: {{ account.obligation.client_name }}</p>
                    <dl class="leads-overview">
                        <div
                            v-for="[key, label] in [
                                ['total_minor', 'Agreed package'],
                                ['received_minor', 'Previously received'],
                                ['pending_minor', 'Remaining balance'],
                            ]"
                            :key="key"
                        >
                            <dt>{{ label }}</dt>
                            <dd>{{ quotationMoney(account.obligation[key], account.obligation.currency) }}</dd>
                        </div>
                    </dl>
                    <TextInput
                        id="payment-amount"
                        label="Payment amount"
                        v-model="amount"
                        inputmode="decimal"
                        required
                        :error="fields.amount?.[0]"
                    />
                    <TextInput
                        id="payment-date"
                        :max="localDate(agency.timezone)"
                        :error="fields.payment_date?.[0]"
                        label="Payment date"
                        type="date"
                        v-model="date"
                        required
                    />
                    <UiSelect
                        id="payment-method"
                        required
                        :error="fields.method?.[0]"
                        label="Payment method"
                        v-model="method"
                    >
                        <option v-for="[value, label] in paymentMethods" :key="value" :value="value">
                            {{ label }}
                        </option>
                    </UiSelect>
                    <TextInput
                        id="payment-reference"
                        :error="fields.transaction_reference?.[0]"
                        label="Transaction reference"
                        v-model="reference"
                        maxlength="191"
                    />
                    <details :open="Object.keys(fields).some((key) => key.startsWith('allocations'))">
                        <summary>Payment milestone allocation (Optional)</summary>
                        <p v-if="fields.allocations" class="field-error">{{ fields.allocations[0] }}</p>
                        <p>
                            Leave all amounts empty to allocate to the earliest dated unpaid milestones, then undated
                            milestones. Explicit allocations must equal the payment.
                        </p>
                        <TextInput
                            v-for="row in account.milestones"
                            :key="row.id"
                            :id="'allocate-' + row.id"
                            :label="
                                row.label +
                                ' · ' +
                                (row.due_date || 'No due date') +
                                ' · remaining ' +
                                quotationMoney(row.pending_minor, account.obligation.currency)
                            "
                            v-model="allocations[row.id]"
                            :error="allocationError(row.id)"
                            inputmode="decimal"
                        />
                    </details>
                    <UiTextarea
                        id="payment-notes"
                        :error="fields.notes?.[0]"
                        label="Notes"
                        v-model="notes"
                        maxlength="5000"
                    />
                    <label v-if="can('proofs')" class="field-label">
                        Private payment proof (PDF, JPG or PNG, up to 10 MB) (Optional)
                        <input
                            type="file"
                            accept="application/pdf,image/jpeg,image/png"
                            @change="proof = $event.target.files[0] || null"
                        />
                    </label>
                    <label v-if="can('receipts')">
                        <input type="checkbox" v-model="generate" />
                        Generate an immutable receipt snapshot (Optional)
                    </label>
                </template>
                <p v-else-if="event && !loading && !error && !account?.obligation && !fields.event_id" role="status">
                    This Event has no agreed payment schedule. Check the pricing in Events.
                </p>
            </fieldset>
            <label v-if="posted && can('proofs')" class="field-label">
                Replace the unposted proof for retry (Optional)
                <input
                    type="file"
                    accept="application/pdf,image/jpeg,image/png"
                    @change="proof = $event.target.files[0] || null"
                />
            </label>
            <p v-if="fields.file" class="field-error">{{ fields.file[0] }}</p>
        </form>
        <p>
            Recording a payment acknowledges money already received. Pixera does not charge a bank account or payment
            provider.
        </p>
        <template #footer>
            <UiButton variant="secondary" :disabled="saving" @click="close">
                {{ posted ? 'Close posted payment' : 'Cancel' }}
            </UiButton>
            <UiButton form="record-payment-form" type="submit" :loading="saving" :disabled="!ready">
                {{ posted ? 'Retry proof upload' : 'Post payment' }}
            </UiButton>
        </template>
    </UiDrawer>
</template>
