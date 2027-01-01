<script setup>
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import { watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { createSettingsApi } from '../api/settingsApi.js';
import { useSettingsForm } from '../composables/useSettingsForm.js';
import { normalizeBrandPreferences } from '../settingsValidation.js';

const props = defineProps({ api: Object, agency: Object, enabled: Boolean, editable: Boolean, attendancePreferences: Boolean });
const emit = defineEmits(['dirty']);
const scope = () => props.agency.id;
const api = createSettingsApi(props.api, { enabled: props.enabled, agency: scope });
const inputs = [['whatsapp_phone', 'WhatsApp', 'tel'], ['instagram_username', 'Instagram', 'text'], ['client_brand_color', 'Client-facing brand colour (#RRGGBB)', 'text'],
    ...(props.attendancePreferences ? [['shift_start', 'Shift start', 'time'], ['shift_end', 'Shift end', 'time'], ['office_location', 'Office location', 'text']] : [])];
async function read(agency) {
    const result = await api.brand(agency);
    for (const key of ['shift_start', 'shift_end']) if (result.data[key]) result.data[key] = result.data[key].slice(0, 5);
    return result;
}
const { draft, loading, loaded, error, fields, dirty, stale, saving, load, save } = useSettingsForm({
    agency: scope, load: read,
    editableFields: [...inputs.map(([key]) => key), 'short_description', 'about_us', 'show_deliverable_deadlines'],
    save: async (input, agency) => {
        const result = await api.saveBrand(normalizeBrandPreferences(input), agency);
        for (const key of ['shift_start', 'shift_end']) if (result.data[key]) result.data[key] = result.data[key].slice(0, 5);
        return result;
    },
});

watch(dirty, value => emit('dirty', value));
if (props.enabled) load();
</script>

<template>
    <UiCard><h3>Brand and attendance preferences</h3>
        <p v-if="!enabled">Brand and attendance preferences are awaiting Settings activation.</p>
        <UiRequestState :loading="loading" :error="error" />
        <UiButton v-if="stale || (error && !loaded)" variant="secondary" @click="load">Reload preferences</UiButton>
        <form v-if="loaded" class="settings-form" @submit.prevent="save">
            <fieldset class="admin-grid" :disabled="!editable || saving">
                <TextInput v-for="[key, label, type] in inputs" :id="'brand-' + key" :key="key" :label="label" :type="type"
                    v-model="draft[key]" :error="fields[key]?.[0]" />
                <TextInput id="studio-description" label="Studio description" v-model="draft.short_description" maxlength="160" :error="fields.short_description?.[0]" />
                <UiTextarea id="studio-about" label="About studio" v-model="draft.about_us" maxlength="10000" :error="fields.about_us?.[0]" />
                <label><input type="checkbox" v-model="draft.show_deliverable_deadlines"> Show deliverable deadlines in client-facing preferences (Optional)</label>
            </fieldset>
            <UiButton v-if="editable" type="submit" :disabled="!dirty || stale" :loading="saving">Save preferences</UiButton>
        </form>
    </UiCard>
</template>
