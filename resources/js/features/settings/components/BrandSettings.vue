<script setup>
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import UiImageUpload from '../../../components/ui/UiImageUpload.vue';
import { createSettingsApi } from '../api/settingsApi.js';
import { useSettingsForm } from '../composables/useSettingsForm.js';
import { normalizeBrandPreferences } from '../settingsValidation.js';

const props = defineProps({ api: Object, agency: Object, enabled: Boolean, editable: Boolean, attendancePreferences: Boolean });
const emit = defineEmits(['dirty']);
const scope = () => props.agency.id;
const api = createSettingsApi(props.api, { enabled: props.enabled, agency: scope });
const inputs = [['whatsapp_phone', 'WhatsApp', 'tel'], ['instagram_username', 'Instagram', 'text'], ['client_brand_color', 'Client-facing brand colour (#RRGGBB)', 'text'],
    ...(props.attendancePreferences ? [['shift_start', 'Shift start', 'time'], ['shift_end', 'Shift end', 'time'], ['office_location', 'Office location', 'text']] : [])];
const cover = ref('');
const fileUrl = ref('');
const coverError = ref('');
const coverBusy = ref(false);
const confirming = ref(false);
let generation = 0;

async function read(agency) {
    const result = await api.brand(agency);
    cover.value = result.data.cover_url || '';
    for (const key of ['shift_start', 'shift_end']) if (result.data[key]) result.data[key] = result.data[key].slice(0, 5);
    return result;
}
const { draft, loading, loaded, error, fields, revision, dirty, stale, saving, load, save } = useSettingsForm({
    agency: scope, load: read,
    editableFields: [...inputs.map(([key]) => key), 'short_description', 'about_us', 'show_deliverable_deadlines'],
    save: async (input, agency) => {
        const result = await api.saveBrand(normalizeBrandPreferences(input), agency);
        for (const key of ['shift_start', 'shift_end']) if (result.data[key]) result.data[key] = result.data[key].slice(0, 5);
        return result;
    },
});

async function previewCover() {
    const ticket = ++generation;
    if (fileUrl.value) URL.revokeObjectURL(fileUrl.value);
    fileUrl.value = '';
    if (!cover.value) return;
    try {
        const blob = await api.cover();
        if (ticket === generation) fileUrl.value = URL.createObjectURL(blob);
    } catch (failure) {
        if (ticket === generation) coverError.value = failure.message;
    }
}
async function changeCover(file) {
    if (coverBusy.value || dirty.value || stale.value) return;
    coverError.value = '';
    coverBusy.value = true;
    try {
        await (file ? api.uploadCover(file, revision.value) : api.removeCover(revision.value));
        confirming.value = false;
        await load();
        await previewCover();
    } catch (failure) { coverError.value = failure.message; }
    finally { coverBusy.value = false; }
}
watch(dirty, value => emit('dirty', value));
onBeforeUnmount(() => { generation++; if (fileUrl.value) URL.revokeObjectURL(fileUrl.value); emit('dirty', false); });
if (props.enabled) load().then(ok => { if (ok && generation === 0) previewCover(); });
</script>

<template>
    <UiCard><h3>Brand and attendance preferences</h3>
        <p v-if="!enabled">Brand and cover preferences are awaiting Settings activation.</p>
        <UiRequestState :loading="loading" :error="error" />
        <UiButton v-if="stale || (error && !loaded)" variant="secondary" @click="load">Reload preferences</UiButton>
        <form v-if="loaded" class="settings-form" @submit.prevent="save">
            <fieldset class="admin-grid" :disabled="!editable || saving || coverBusy">
                <TextInput v-for="[key, label, type] in inputs" :id="'brand-' + key" :key="key" :label="label" :type="type"
                    v-model="draft[key]" :error="fields[key]?.[0]" />
                <TextInput id="studio-description" label="Studio description" v-model="draft.short_description" maxlength="160" :error="fields.short_description?.[0]" />
                <UiTextarea id="studio-about" label="About studio" v-model="draft.about_us" maxlength="10000" :error="fields.about_us?.[0]" />
                <label><input type="checkbox" v-model="draft.show_deliverable_deadlines"> Show deliverable deadlines in client-facing preferences</label>
            </fieldset>
            <UiButton v-if="editable" type="submit" :disabled="!dirty || stale || coverBusy" :loading="saving">Save preferences</UiButton>
        </form>
        <section v-if="loaded" class="settings-form"><h3>Private cover</h3>
            <img v-if="fileUrl" class="settings-image" :src="fileUrl" alt="Current studio cover">
            <div v-if="editable" class="admin-actions">
                <UiImageUpload :limit="4" :busy="coverBusy || dirty || stale || saving" label="Upload or replace cover" @file="changeCover" />
                <UiButton v-if="cover" variant="secondary" :disabled="coverBusy || dirty || stale || saving" @click="confirming = true">Remove cover</UiButton>
            </div>
            <p v-if="coverError" role="alert" class="error-callout">{{ coverError }}</p>
        </section>
    </UiCard>
    <ConfirmDialog :open="confirming" :working="coverBusy" :message="coverError || 'Remove this private cover?'" @confirm="changeCover()" @cancel="confirming = false" />
</template>
