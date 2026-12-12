<script setup>
import { computed, reactive, ref } from 'vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { useWorkforcePage } from '../useWorkforceRequest.js';
import { formatDate } from '../routes.js';

const props = defineProps({ agency: Object, api: Object, capabilities: Array });
const page = ref(1);
const form = reactive({ date: '', name: '' });
const editing = ref(null);
const archiving = ref(null);
const canManage = computed(() => props.capabilities.includes('holidays.manage'));
const { data, error, fields, loading, saving, save, request } = useWorkforcePage(props, () => 'holidays?page=' + page.value);
function reset() { editing.value = null; Object.assign(form, { date: '', name: '' }); }
function edit(item) { editing.value = item; Object.assign(form, { date: item.date, name: item.name }); }
function submit() {
    const item = editing.value;
    const input = item ? { ...form, expected_revision: item.revision } : { ...form };
    return save(() => request(item ? 'holidays/' + item.id : 'holidays', item ? 'PATCH' : 'POST', input), reset);
}
function archive() {
    const item = archiving.value;
    return save(() => request('holidays/' + item.id, 'DELETE', { expected_revision: item.revision }),
        () => { archiving.value = null; if (editing.value?.id === item.id) reset(); });
}
</script>

<template>
    <UiRequestState :loading="loading" :error="error" />
    <div v-if="data" class="workforce-split">
        <UiCard><div class="workforce-toolbar"><h3>Studio holidays</h3><span>{{ data.total }}</span></div>
            <EmptyState v-if="!data.data.length" title="No holidays added" description="Published studio holidays will appear here." icon="calendar" />
            <ul class="workforce-list">
                <li v-for="item in data.data" :key="item.id" class="workforce-toolbar">
                    <div><strong>{{ item.name }}</strong><p>{{ formatDate(item.date) }}</p></div>
                    <div v-if="canManage" class="workforce-controls">
                        <UiButton variant="secondary" @click="edit(item)">Edit</UiButton>
                        <UiButton variant="secondary" @click="archiving = item">Archive</UiButton>
                    </div>
                </li>
            </ul>
            <ListPagination v-if="data.last_page > 1" :meta="data" :loading="loading || saving" @page="page = $event" />
        </UiCard>
        <UiCard v-if="canManage"><h3>{{ editing ? 'Edit holiday' : 'Add a holiday' }}</h3>
            <form class="workforce-form" @submit.prevent="submit">
                <TextInput id="holiday-date" v-model="form.date" label="Date" type="date" required :error="fields.date?.[0]" />
                <TextInput id="holiday-name" v-model="form.name" label="Name" maxlength="120" required :error="fields.name?.[0]" />
                <div class="workforce-controls">
                    <UiButton type="submit" :disabled="!form.date || !form.name.trim()" :loading="saving">{{ editing ? 'Save' : 'Add' }}</UiButton>
                    <UiButton v-if="editing" variant="secondary" @click="reset">Cancel</UiButton>
                </div>
            </form>
        </UiCard>
    </div>
    <ConfirmDialog :open="!!archiving" :working="saving" message="Archive this studio holiday?"
        @confirm="archive" @cancel="archiving = null" />
</template>
