<script setup>
import { reactive, ref, watch } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import ClientLeadSelect from './ClientLeadSelect.vue';
import { clientContact, clientInput } from '../clientConversion.js';

const props = defineProps({
    api: Object, agency: String, leadId: String, initial: Object, suggestion: Object,
    fields: { type: Object, default: () => ({}) }, busy: Boolean,
});
const emit = defineEmits(['submit', 'dirty', 'ready']);
const source = ref(null);
const form = reactive(clientContact(props.initial));

function select(lead) {
    source.value = lead;
    Object.assign(form, clientContact(lead, lead && props.suggestion));
    emit('ready', !!lead);
}

watch(form, () => emit('dirty', !!(props.initial || source.value)));
function submit() {
    if (props.busy) return;
    const input = clientInput(form, props.initial, source.value);
    if (input) emit('submit', input);
}
</script>

<template>
    <form id="client-form" class="settings-form" @submit.prevent="submit">
        <ClientLeadSelect v-if="!initial" :api="api" :agency="agency" :lead-id="leadId" :busy="busy"
            :error="fields.lead_id?.[0] || fields.expected_revision?.[0]" @select="select">
            <template #empty><slot name="empty" /></template>
        </ClientLeadSelect>
        <template v-if="initial || source">
            <h3>Client information</h3>
            <TextInput id="client-name" label="Name" v-model="form.name" :error="fields.name?.[0]" required maxlength="150" :disabled="busy" />
            <div class="client-form-pair">
                <TextInput id="client-phone" label="Phone" v-model="form.phone" :error="fields.phone?.[0]" type="tel" maxlength="32" :disabled="busy" />
                <TextInput id="client-city" label="City" v-model="form.city" :error="fields.city?.[0]" maxlength="120" :disabled="busy" />
            </div>
            <TextInput id="client-email" label="Email" v-model="form.email" :error="fields.email?.[0]" type="email" maxlength="254" :disabled="busy" />
            <UiTextarea id="client-notes" label="Internal client notes" v-model="form.notes" :error="fields.notes?.[0]" maxlength="5000" :disabled="busy" />
        </template>
    </form>
</template>
