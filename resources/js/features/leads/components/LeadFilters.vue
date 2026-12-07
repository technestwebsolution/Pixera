<script setup>
import { reactive, watch } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import { label, stages } from '../format.js';
const props = defineProps({ value: Object, busy: Boolean, options: Object });
const emit = defineEmits(['apply', 'options', 'lookup']);
const draft = reactive({ ...props.value });
watch(() => props.value, value => { for (const key of Object.keys(draft)) delete draft[key]; Object.assign(draft, value); });
</script>

<template>
    <details class="leads-filter-panel" @toggle="$event.target.open && emit('options')">
        <summary>Filters and sorting</summary>
        <form class="settings-form" @submit.prevent="emit('apply', { ...draft })">
            <div class="admin-grid">
                <UiSelect id="lead-filter-source" label="Source" v-model="draft.source_id">
                    <option value="">All sources</option><option v-for="row in options?.sources?.data" :key="row.id" :value="row.id">{{ row.name }}</option>
                </UiSelect>
                <UiSelect id="lead-filter-member" label="Assigned member" v-model="draft.assigned_membership_id">
                    <option value="">Anyone</option><option v-for="row in options?.members?.data" :key="row.id" :value="row.id">{{ row.name }}</option>
                </UiSelect>
                <TextInput v-for="[key, title] in [['event_from','Event from'],['event_to','Event to'],['follow_from','Follow-up from'],['follow_to','Follow-up to']]" :key="key" :id="'filter-' + key" :label="title" type="date" v-model="draft[key]" />
                <UiSelect id="lead-filter-follow" label="Follow-up status" v-model="draft.follow_status">
                    <option value="">Any status</option><option v-for="value in ['today','upcoming','overdue','completed','cancelled']" :key="value" :value="value">{{ label(value) }}</option>
                </UiSelect>
                <UiSelect id="lead-filter-sort" label="Sort by" v-model="draft.sort">
                    <option value="">Newest first</option><option value="created_at">Created</option><option value="event_date">Event date</option><option value="follow_date">Follow-up date</option><option value="value_minor">Estimated value (within each currency)</option>
                </UiSelect>
                <UiSelect id="lead-filter-direction" label="Sort direction" v-model="draft.direction"><option value="">Descending</option><option value="asc">Ascending</option><option value="desc">Descending</option></UiSelect>
                <label><input type="checkbox" v-model="draft.mine"> My leads</label>
                <label><input type="checkbox" v-model="draft.archived"> Archived records</label>
            </div>
            <div class="admin-actions"><UiButton type="submit" :disabled="busy">Apply filters</UiButton><UiButton variant="secondary" @click="emit('apply', {})">Clear filters</UiButton></div>
        </form>
    </details>
</template>
