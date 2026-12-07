<script setup>
import { computed, reactive, ref } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import WorkforceStatus from '../components/WorkforceStatus.vue';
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
    <WorkforceStatus :loading="loading" :error="error" />
    <div v-if="data" class="workforce-split">
        <UiCard><div class="workforce-toolbar"><h3>Studio holidays</h3><span>{{ data.total }}</span></div>
            <p v-if="!data.data.length" class="workforce-muted">No holidays added.</p>
            <ul class="workforce-list">
                <li v-for="item in data.data" :key="item.id" class="workforce-toolbar">
                    <div><strong>{{ item.name }}</strong><p>{{ formatDate(item.date) }}</p></div>
                    <div v-if="canManage" class="workforce-controls">
                        <UiButton variant="secondary" @click="edit(item)">Edit</UiButton>
                        <UiButton variant="secondary" @click="archiving = item">Archive</UiButton>
                    </div>
                </li>
            </ul>
            <div v-if="data.last_page > 1" class="workforce-controls">
                <UiButton variant="secondary" :disabled="page === 1" @click="page--">Previous</UiButton>
                <UiButton variant="secondary" :disabled="page >= data.last_page" @click="page++">Next</UiButton>
            </div>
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
