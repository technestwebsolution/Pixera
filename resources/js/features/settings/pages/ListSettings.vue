<script setup>
import { computed, reactive, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { useRequestState } from '../../../composables/useRequestState.js';;
import { createSettingsApi } from '../api/settingsApi.js';
import { masterListCategories } from '../settingsCatalog.js';

const props = defineProps({ api: Object, agency: Object, enabled: Boolean, capabilities: Array });
const api = createSettingsApi(props.api, { enabled: props.enabled, agency: () => props.agency.id });
const category = ref(masterListCategories[0]);
const archived = ref(false);
const page = ref(1);
const editing = ref(null);
const confirming = ref(null);
const form = reactive({ name: '', sort_order: '0' });
const canEdit = computed(() => props.capabilities.includes('agency.settings.update'));
const { data, error, fields, loading, saving, load, save } = useRequestState(async () => ({
    data: await api.list(category.value, { page: page.value, archived: Number(archived.value) }),
}));
function edit(row = null) {
    editing.value = row;
    form.name = row?.name || '';
    form.sort_order = String(row?.sort_order ?? 0);
}
function submit() {
    const row = editing.value;
    return save(() => api.saveItem(category.value, { name: form.name, ...(form.sort_order === '' ? {} : { sort_order: form.sort_order }), expected_revision: row?.revision ?? 0 }, row?.id), () => edit());
}
function toggleArchive() {
    const row = confirming.value;
    return save(() => api.saveItem(category.value, { expected_revision: row.revision, archived: !row.archived }, row.id),
        () => { confirming.value = null; edit(); });
}
watch([category, archived], () => { page.value = 1; edit(); });
watch([category, archived, page], () => { if (props.enabled) load(); }, { immediate: true });
</script>

<template>
    <UiCard><h3>Lists</h3>
        <p v-if="!enabled">List management is awaiting Settings activation.</p>
        <template v-else>
            <div class="admin-grid">
                <UiSelect id="settings-list-category" label="Category" v-model="category" :disabled="saving">
                    <option v-for="kind in masterListCategories" :key="kind" :value="kind">{{ kind.replaceAll('_', ' ') }}</option>
                </UiSelect>
                <label><input type="checkbox" v-model="archived" :disabled="saving"> Include archived (Optional)</label>
            </div>
            <UiRequestState :loading="loading" :error="error" />
            <UiButton v-if="error" variant="secondary" @click="edit(); load()">Reload list</UiButton>
            <p v-if="data && !data.data.length">No list items.</p>
            <ul v-if="data" class="settings-list">
                <li v-for="row in data.data" :key="row.id" class="workforce-toolbar">
                    <span>{{ row.name }}<template v-if="row.archived"> · Archived</template></span>
                    <div v-if="canEdit" class="admin-actions">
                        <UiButton variant="secondary" :disabled="saving" @click="edit(row)">Edit</UiButton>
                        <UiButton variant="secondary" :disabled="saving" @click="confirming = row">{{ row.archived ? 'Restore' : 'Archive' }}</UiButton>
                    </div>
                </li>
            </ul>
            <ListPagination :meta="data?.meta" :loading="loading || saving" @page="page = $event" />
            <form v-if="canEdit" class="settings-form" @submit.prevent="submit">
                <h3>{{ editing ? 'Edit list item' : 'Add list item' }}</h3>
                <TextInput id="list-name" label="Name" v-model="form.name" maxlength="100" required :error="fields.name?.[0]" />
                <TextInput id="list-order" label="Sort order" type="number" min="0" max="1000000" v-model="form.sort_order" :error="fields.sort_order?.[0]" />
                <div class="admin-actions"><UiButton type="submit" :loading="saving" :disabled="loading || !form.name.trim()">Save item</UiButton>
                    <UiButton v-if="editing" variant="secondary" @click="edit()">Cancel edit</UiButton>
                </div>
            </form>
        </template>
    </UiCard>
    <ConfirmDialog :open="!!confirming" :working="saving" :message="error || (confirming?.archived ? 'Restore this list item?' : 'Archive this list item?')"
        @confirm="toggleArchive" @cancel="confirming = null" />
</template>
