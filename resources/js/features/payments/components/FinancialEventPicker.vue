<script setup>
import { ref, watch, onBeforeUnmount } from 'vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
const props = defineProps({
    api: Object,
    agency: Object,
    clientId: String,
    pending: Boolean,
    operational: Boolean,
    fieldError: String,
});
const model = defineModel({ type: String, default: '' });
const rows = ref(null),
    search = ref(''),
    error = ref(''),
    loading = ref(false);
let epoch = 0,
    controller,
    timer;
async function load(page = 1) {
    const ticket = ++epoch;
    rows.value = null;
    controller?.abort();
    controller = new AbortController();
    loading.value = true;
    error.value = '';
    const query = new URLSearchParams({
        section: props.pending ? 'pending' : 'overview',
        search: search.value,
        page,
        ...(props.clientId ? { client_id: props.clientId } : {}),
    });
    try {
        const response = props.operational
            ? await props.api.projectsRequest(
                  '?' + new URLSearchParams({ search: search.value, page }),
                  'GET',
                  undefined,
                  props.agency.id,
                  controller.signal,
              )
            : await props.api.paymentsRequest('?' + query, 'GET', undefined, props.agency.id, controller.signal);
        if (ticket === epoch) rows.value = props.operational ? response.data : response.data.records;
    } catch (e) {
        if (ticket === epoch) error.value = e.message;
    } finally {
        if (ticket === epoch) loading.value = false;
    }
}
watch(
    () => [props.agency.id, props.clientId],
    () => {
        search.value = '';
        clearTimeout(timer);
        load();
    },
    { immediate: true },
);
watch(
    search,
    () => {
        epoch++;
        controller?.abort();
        rows.value = null;
        loading.value = true;
        clearTimeout(timer);
        timer = setTimeout(() => load(), 300);
    },
    { flush: 'sync' },
);
onBeforeUnmount(() => {
    epoch++;
    controller?.abort();
    clearTimeout(timer);
});
</script>
<template>
    <div class="settings-form">
        <TextInput
            id="financial-event-search"
            :label="operational ? 'Search Events' : 'Search agreed Events'"
            type="search"
            v-model="search"
            maxlength="160"
        />
        <UiRequestState :loading="loading" :error="error" />
        <UiSelect id="financial-event-choice" label="Event" :required="pending" :error="fieldError" v-model="model">
            <option value="">
                {{ operational ? 'No linked Event' : pending ? 'Select an unpaid confirmed Event' : 'All Events' }}
            </option>
            <option
                v-if="model && !rows?.data?.some((row) => (operational ? row.id : row.event_id) === model)"
                :value="model"
            >
                Selected Event
            </option>
            <option v-for="row in rows?.data || []" :key="row.id" :value="operational ? row.id : row.event_id">
                {{ operational ? row.title : row.event_title }} · {{ row.client_name }}
            </option>
        </UiSelect>
        <p v-if="pending && !loading && !error && rows && !rows.data.length" role="status" class="field-hint">
            {{
                search
                    ? 'No matching unpaid Event. Clear the search or try the Event name or number.'
                    : 'No unpaid Event available. Confirm the Event and agree pricing in Events, or choose another client.'
            }}
        </p>
        <ListPagination :meta="rows" @page="load" />
    </div>
</template>
