<script setup>
import UiSearchSelect from '../../../components/ui/UiSearchSelect.vue';

const props = defineProps({
    api: Object,
    agency: Object,
    clientId: String,
    pending: Boolean,
    operational: Boolean,
    disabled: Boolean,
    fieldError: String,
});
const model = defineModel({ type: String, default: '' });

async function events(search, page, signal) {
    const query = new URLSearchParams({ search, page });
    if (!props.operational) {
        query.set('section', props.pending ? 'pending' : 'overview');
        if (props.clientId) query.set('client_id', props.clientId);
    }
    const request = props.operational ? props.api.projectsRequest : props.api.paymentsRequest;
    const { data } = await request('?' + query, 'GET', undefined, props.agency.id, signal);
    const results = props.operational ? data : data.records;
    return {
        ...results,
        data: results.data.map(row => ({
            value: props.operational ? row.id : row.event_id,
            label: [props.operational ? row.title : row.event_title, row.event_number, row.client_name]
                .filter(Boolean).join(' · '),
        })),
    };
}
</script>

<template>
    <UiSearchSelect id="financial-event-choice" :key="agency.id + ':' + (clientId || '')"
        v-model="model" label="Event" :lookup="events" :required="pending" :error="fieldError"
        required-message="Select an unpaid Event from the list."
        :disabled="disabled" selected-label="Selected Event"
        :placeholder="disabled ? 'Choose a client first' : pending ? 'Search unpaid Events by name or number' : 'Search Events'"
        :empty="pending ? 'No unpaid Events. Check the agreed price and confirmation in Events.' : 'No available Events.'" />
</template>
