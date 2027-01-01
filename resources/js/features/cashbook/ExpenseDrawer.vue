<script setup>
import { ref, watch } from 'vue';
import { localDate } from '../../services/studioDate.js';
import { expenseInput } from './expenseInput.js';
import FinancialEventPicker from '../payments/components/FinancialEventPicker.vue';
import UiDrawer from '../../components/ui/UiDrawer.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import { createRequestKey } from '../../services/requestKey.js';
import { paymentMethods } from '../payments/paymentsPresentation.js';
const props = defineProps({ open: Boolean, api: Object, agency: Object, capabilities: { type: Array, default: () => [] } });
const emit = defineEmits(['close', 'saved', 'dirty']);
const fields = ref({}),
    form = ref({}),
    saving = ref(false),
    error = ref(''),
    proof = ref(null),
    posted = ref(null);
watch(
    () => props.open,
    (open) => {
        if (!open) return;
        fields.value = {};
        posted.value = null;
        proof.value = null;
        form.value = {
            request_key: createRequestKey(),
            amount: '',
            event_id: null,
            method: 'cash',
            category: 'office',
            payee: '',
            notes: '',
            expense_date: localDate(props.agency.timezone),
        };
        error.value = '';
        emit('dirty', false);
    },
    { immediate: true },
);
function close() {
    if (saving.value) return;
    if (!posted.value && form.value.amount && !window.confirm('Discard this unposted expense?')) return;
    emit('dirty', false);
    if (posted.value) emit('saved');
    emit('close');
}
async function save() {
    if (saving.value) return;
    saving.value = true;
    fields.value = {};
    error.value = '';
    try {
        if (!posted.value) {
            const response = await props.api.cashbookRequest('expenses', 'POST', expenseInput(form.value), props.agency.id);
            posted.value = response.data.id;
            emit('dirty', false);
        }
        if (proof.value) {
            const body = new FormData();
            body.append('file', proof.value);
            await props.api.cashbookRequest('expenses/' + posted.value + '/document', 'POST', body, props.agency.id);
        }
        emit('saved');
        emit('close');
    } catch (e) {
        fields.value = e.fields || {};
        error.value = (posted.value ? 'Expense is posted. Retry only the receipt upload. ' : '') + e.message;
    } finally {
        saving.value = false;
    }
}
</script>
<template>
    <UiDrawer :open="open" title="Record expense" :busy="saving" @close="close">
        <UiRequestState :error="error" />
        <form id="expense-form" class="settings-form" @submit.prevent="save" @input="emit('dirty', true)">
            <fieldset v-if="open" :disabled="saving || !!posted">
                <legend>Expense details</legend>
                <FinancialEventPicker
                    v-if="capabilities.includes('projects.view')"
                    v-model="form.event_id"
                    :field-error="fields.event_id?.[0]"
                    :api="api"
                    :agency="agency"
                    operational
                />
                <TextInput
                    id="expense-payee"
                    label="Paid to"
                    v-model="form.payee"
                    :error="fields.payee?.[0]"
                    maxlength="200"
                    required
                />
                <TextInput
                    id="expense-amount"
                    label="Amount"
                    v-model="form.amount"
                    :error="fields.amount?.[0]"
                    inputmode="decimal"
                    required
                />
                <TextInput
                    id="expense-date"
                    :max="localDate(agency.timezone)"
                    label="Expense date"
                    v-model="form.expense_date"
                    :error="fields.expense_date?.[0]"
                    type="date"
                    required
                />
                <UiSelect id="expense-method" label="Method" v-model="form.method" :error="fields.method?.[0]" required>
                    <option v-for="[key, label] in paymentMethods" :key="key" :value="key">{{ label }}</option>
                </UiSelect>
                <UiSelect
                    id="expense-category"
                    label="Category"
                    v-model="form.category"
                    :error="fields.category?.[0]"
                    required
                >
                    <option
                        v-for="value in [
                            'travel',
                            'employee',
                            'equipment',
                            'editing',
                            'album',
                            'marketing',
                            'office',
                            'other',
                        ]"
                        :key="value"
                        :value="value"
                    >
                        {{ value }}
                    </option>
                </UiSelect>
                <UiTextarea
                    id="expense-notes"
                    label="Notes"
                    v-model="form.notes"
                    :error="fields.notes?.[0]"
                    maxlength="5000"
                />
            </fieldset>
            <label v-if="capabilities.includes('cashbook.documents')" class="field-label">
                Private receipt (PDF, JPG or PNG, up to 10 MB) (Optional)
                <input
                    type="file"
                    accept="application/pdf,image/jpeg,image/png"
                    :disabled="saving"
                    @change="proof = $event.target.files[0] || null"
                />
            </label>
            <p v-if="fields.file" class="field-error">{{ fields.file[0] }}</p>
        </form>
        <template #footer>
            <UiButton variant="secondary" :disabled="saving" @click="close">Cancel</UiButton>
            <UiButton form="expense-form" type="submit" :loading="saving">
                {{ posted ? 'Retry receipt upload' : 'Post expense' }}
            </UiButton>
        </template>
    </UiDrawer>
</template>
