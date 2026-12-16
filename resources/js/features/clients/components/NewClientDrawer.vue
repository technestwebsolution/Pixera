<script setup>
import { onBeforeUnmount, ref } from 'vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiDrawer from '../../../components/ui/UiDrawer.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { leadRequestKey } from '../../leads/format.js';
import { clientContactQuery } from '../clientConversion.js';
import ClientForm from './ClientForm.vue';

const props = defineProps({ api: Object, agency: String, leadId: String, suggestion: Object });
const emit = defineEmits(['close', 'created']);
const requestKey = leadRequestKey();
const busy = ref(false);
const ready = ref(false);
const dirty = ref(false);
const error = ref('');
const fields = ref({});
const controller = new AbortController();
onBeforeUnmount(() => controller.abort());

function close() {
    if (!busy.value && (!dirty.value || window.confirm('Discard unsaved client changes?'))) emit('close');
}

async function save(input) {
    if (busy.value) return;
    busy.value = true;
    fields.value = {};
    error.value = '';
    const agency = props.agency;
    const { signal } = controller;
    try {
        const query = clientContactQuery(input);
        const matches = query ? (await props.api.clientsRequest('duplicates?' + query, 'GET', undefined, agency, signal)).data : [];
        if (signal.aborted || agency !== props.agency) return;
        if (matches.length && !window.confirm('Matching clients exist: ' + matches.map(row => row.name).join(', ') + '. Create a separate client?')) return;
        const result = await props.api.clientsRequest('', 'POST', {
            ...input, request_key: requestKey, duplicate_reviewed: !!matches.length,
        }, agency);
        if (!signal.aborted && agency === props.agency) emit('created', result.data);
    } catch (failure) {
        fields.value = failure.fields || {};
        error.value = fields.value.duplicate_reviewed?.[0] || failure.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiDrawer open title="New client" :busy="busy" @close="close">
        <UiRequestState :error="error" />
        <ClientForm :api="api" :agency="agency" :lead-id="leadId" :suggestion="suggestion" :fields="fields"
            :busy="busy" @ready="ready = $event" @dirty="dirty = $event" @submit="save" />
        <template #footer>
            <UiButton variant="secondary" :disabled="busy" @click="close">Cancel</UiButton>
            <UiButton form="client-form" type="submit" :disabled="!ready" :loading="busy">Convert to client</UiButton>
        </template>
    </UiDrawer>
</template>
