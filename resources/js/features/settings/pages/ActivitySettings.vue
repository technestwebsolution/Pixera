<script setup>
import UiDataTable from '../../../components/ui/UiDataTable.vue';
import { reactive, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { attendanceTime } from '../../workforce/routes.js';
import { useRequestState } from '../../../composables/useRequestState.js';;

const props = defineProps({ api: Object, agency: Object });
const filters = reactive({ search: '', date_from: '', date_to: '', actor_user_id: '', event: '' });
const applied = ref({});
const page = ref(1);
const { data, loading, error, fields, load } = useRequestState(async () => ({
    data: await props.api.agencyAudit({ ...applied.value, page: page.value }, props.agency.id),
}));
function apply() {
    page.value = 1;
    applied.value = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
}
function dateLabel(value, timezone) {
    if (!value) return '—';
    return new Intl.DateTimeFormat(undefined, { timeZone: timezone || 'UTC', dateStyle: 'medium' }).format(new Date(value))
        + ' ' + attendanceTime(value, timezone || 'UTC');
}
watch([applied, page], load, { immediate: true });
</script>

<template>
    <UiCard><h3>Activity Log</h3>
        <form class="settings-form" @submit.prevent="apply">
            <div class="admin-grid">
                <TextInput id="audit-search" label="Search event codes" v-model="filters.search" :error="fields.search?.[0]" maxlength="100" />
                <TextInput id="audit-event" label="Exact event code" v-model="filters.event" :error="fields.event?.[0]" maxlength="100" />
                <TextInput id="audit-from" label="From date" type="date" v-model="filters.date_from" :error="fields.date_from?.[0]" />
                <TextInput id="audit-to" :min="filters.date_from || undefined" label="To date" type="date" v-model="filters.date_to" :error="fields.date_to?.[0]" />
                <TextInput id="audit-actor" label="Actor ID" type="number" min="1" v-model="filters.actor_user_id" :error="fields.actor_user_id?.[0]" />
            </div>
            <UiButton type="submit" :loading="loading">Apply filters</UiButton>
        </form>
        <UiRequestState :loading="loading" :error="error" />
        <p v-if="data && !data.data.length">No activity matches these filters.</p>
        <UiDataTable v-if="data?.data.length" label="Studio activity">
                <thead><tr><th scope="col">Time</th><th scope="col">Event</th><th scope="col">Actor (current name)</th><th scope="col">Details</th></tr></thead>
                <tbody><tr v-for="row in data.data" :key="row.id">
                    <td>{{ dateLabel(row.created_at, data.meta.timezone) }}</td><th scope="row">{{ row.description }}<br><code>{{ row.event }}</code></th>
                    <td>{{ row.actor_name || row.actor_kind }}<template v-if="row.actor_user_id"> · {{ row.actor_user_id }}</template></td>
                    <td>{{ row.changes.fields.join(', ') || row.changes.category || '—' }}</td>
                </tr></tbody>
            </UiDataTable>
        <ListPagination :meta="data?.meta" :loading="loading" @page="page = $event" />
    </UiCard>
</template>
