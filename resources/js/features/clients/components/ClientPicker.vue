<script setup>
import { ref, watch } from 'vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiSearchSelect from '../../../components/ui/UiSearchSelect.vue';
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
const mode = ref(model.value?.create_new ? 'new' : 'existing');

async function clients(search, page, signal) {
    const query = new URLSearchParams({ search, status: 'active', page });
    const { data } = await props.api.clientsRequest('?' + query, 'GET', undefined, props.agency, signal);
    return {
        ...data,
        data: data.data.map(row => ({
            value: row.id,
            label: [row.name, row.phone || row.email || row.city].filter(Boolean).join(' · '),
        })),
    };
}

watch(mode, value => {
    model.value = value === 'new' ? { create_new: true, duplicate_reviewed: false } : {};
});
</script>
<template>
    <div class="settings-form">
        <p>{{ contextMessage }}</p>
        <UiSelect v-if="canCreate" id="conversion-mode" required label="Client choice" v-model="mode">
            <option value="existing">Select existing client</option>
            <option v-if="canCreate" value="new">Create client from lead</option>
        </UiSelect>
        <UiSearchSelect v-if="mode === 'existing'" :key="agency" id="conversion-client"
            label="Existing client" placeholder="Search by name, phone or email" :lookup="clients"
            :selected-label="selectedClient?.name || 'Selected client'" empty="No active clients available."
            :required="required" required-message="Select an existing client from the list." :error="error" :model-value="model.client_id || ''"
            @update:model-value="model = { client_id: $event }" />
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
