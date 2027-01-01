<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';

const props = defineProps({ api: Object, agency: String, leadId: String, busy: Boolean, error: String });
const emit = defineEmits(['select']);
const search = ref('');
const results = ref(null);
const loading = ref(false);
const failure = ref('');
const selected = ref(null);
let controller, timer;

async function load(page = 1) {
    controller?.abort();
    controller = new AbortController();
    const { signal } = controller;
    loading.value = true;
    failure.value = '';
    const query = new URLSearchParams(props.leadId ? { lead_id: props.leadId } : { search: search.value.trim(), page });
    try {
        const response = await props.api.clientsRequest('lead-options?' + query, 'GET', undefined, props.agency, signal);
        if (signal.aborted) return;
        results.value = response.data;
        if (props.leadId) select(props.leadId);
    } catch (error) {
        if (!signal.aborted) failure.value = error.message;
    } finally {
        if (!signal.aborted) loading.value = false;
    }
}

function select(id) {
    selected.value = results.value?.data.find(row => row.id === id) || null;
    emit('select', selected.value);
}

watch(search, () => {
    clearTimeout(timer);
    controller?.abort();
    loading.value = true;
    timer = setTimeout(() => load(), 300);
});
onBeforeUnmount(() => { clearTimeout(timer); controller?.abort(); });
load();
</script>

<template>
    <section class="client-lead-select settings-form" aria-label="Source lead">
        <template v-if="selected">
            <div class="workforce-toolbar">
                <div><p class="studio-eyebrow">Source lead</p><strong>{{ selected.name }}</strong></div>
                <UiButton v-if="!leadId" variant="secondary" :disabled="busy" @click="select(''); load()">Change lead</UiButton>
            </div>
            <p class="muted">Saving links this client to the lead and marks it Won.</p>
        </template>
        <template v-else>
            <TextInput v-if="!leadId" id="client-lead-search" v-model="search" type="search" label="Search leads"
                placeholder="Name, phone or email" maxlength="160" @keydown.enter.prevent />
            <UiRequestState :loading="loading" :error="failure" />
            <UiButton v-if="failure" variant="secondary" @click="load()">Retry</UiButton>
            <template v-else-if="results && !loading">
                <template v-if="results.data.length">
                    <UiSelect id="client-lead" :error="error" label="Lead" required model-value="" @update:model-value="select">
                        <option value="">Select a lead</option>
                        <option v-for="lead in results.data" :key="lead.id" :value="lead.id">
                            {{ lead.name }} · {{ lead.phone || lead.email }}
                        </option>
                    </UiSelect>
                    <ListPagination v-if="results.last_page > 1" :meta="results" @page="load" />
                </template>
                <p v-else-if="leadId" role="status">This lead is unavailable or already linked. Select an existing client.</p>
                <p v-else-if="search" role="status">No eligible leads match your search.</p>
                <template v-else>
                    <p role="status">No leads available. You need a lead that hasn’t been linked to a client yet.</p>
                    <slot name="empty" />
                </template>
            </template>
        </template>
        <p v-if="error && selected" class="field-error" role="alert">{{ error }}</p>
    </section>
</template>
