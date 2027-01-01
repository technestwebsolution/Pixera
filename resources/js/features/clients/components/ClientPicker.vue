<script setup>
import { ref, watch, onBeforeUnmount } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
const props = defineProps({
    required: Boolean,
    error: String,
    duplicateError: String,
    api: Object,
    agency: String,
    canCreate: Boolean,
    lead: Object,
    selectedClient: Object,
    contextMessage: { type: String, default: 'Won leads must link to a client. Existing client information is preserved.' },
});
const model = defineModel({ default: () => ({}) });
const search = ref(''),
    rows = ref(null),
    lookupError = ref(''),
    mode = ref('existing');
let timer,
    controller,
    epoch = 0;
async function load(page = 1) {
    const ticket = ++epoch;
    lookupError.value = '';
    controller?.abort();
    controller = new AbortController();
    try {
        const result = await props.api.clientsRequest(
            '?' + new URLSearchParams({ search: search.value, status: 'active', page }),
            'GET',
            undefined,
            props.agency,
            controller.signal,
        );
        if (ticket === epoch) rows.value = result.data;
    } catch (e) {
        if (ticket === epoch && e.name !== 'AbortError') lookupError.value = e.message;
    }
}
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(() => load(), 300);
});
watch(mode, (value) => {
    model.value = value === 'new' ? { create_new: true, duplicate_reviewed: false } : {};
});
load();
onBeforeUnmount(() => {
    epoch++;
    controller?.abort();
    clearTimeout(timer);
});
</script>
<template>
    <div class="settings-form">
        <p>{{ contextMessage }}</p>
        <UiSelect v-if="canCreate" id="conversion-mode" required label="Client choice" v-model="mode">
            <option value="existing">Select existing client</option>
            <option v-if="canCreate" value="new">Create client from lead</option>
        </UiSelect>
        <template v-if="mode === 'existing'">
            <TextInput id="conversion-client-search" label="Search clients" v-model="search" maxlength="160" />
            <UiRequestState :error="lookupError" />
            <UiSelect
                id="conversion-client"
                :required="required"
                :error="props.error"
                label="Existing client"
                :model-value="model.client_id || ''"
                @update:model-value="model = { client_id: $event }"
            >
                <option value="">Select client</option>
                <option
                    v-if="model.client_id && !rows?.data?.some((r) => r.id === model.client_id)"
                    :value="model.client_id"
                >
                    {{ selectedClient?.name || 'Selected client' }}
                </option>
                <option v-for="row in rows?.data || []" :key="row.id" :value="row.id">
                    {{ row.name }} · {{ row.phone || row.email || row.city || 'No contact recorded' }}
                </option>
            </UiSelect>
            <p v-if="rows && !rows.data.length" role="status">
                {{
                    search ? 'No matching active clients. Try another name or phone number.' : 'No active clients available.'
                }}
            </p>
            <ListPagination :meta="rows" @page="load" />
        </template>
        <template v-else>
            <p>Create {{ lead?.name }} using this lead’s contact and notes. No login identity will be created.</p>
            <label>
                <input
                    type="checkbox"
                    :aria-invalid="!!duplicateError"
                    :checked="model.duplicate_reviewed"
                    @change="model = { ...model, duplicate_reviewed: $event.target.checked }"
                />
                I have reviewed matching contacts and confirm a separate client if a match exists.
                {{ duplicateError ? '(Required)' : '(Optional)' }}
            </label>
            <p v-if="duplicateError" class="field-error" role="alert">{{ duplicateError }}</p>
        </template>
    </div>
</template>
