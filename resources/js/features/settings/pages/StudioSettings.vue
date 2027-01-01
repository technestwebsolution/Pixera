<script setup>
import { ref } from 'vue';
import SettingsPanel from '../../administration/components/SettingsPanel.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { useRequestState } from '../../../composables/useRequestState.js';;
import BrandSettings from '../components/BrandSettings.vue';

const props = defineProps({ api: Object, agency: Object, capabilities: Array, enabled: Boolean, attendancePreferences: Boolean });
const emit = defineEmits(['dirty', 'refresh']);
const confirming = ref(false);
const profileDirty = ref(false);
const brandDirty = ref(false);
function reportDirty(section, value) {
    if (section === 'profile') profileDirty.value = value;
    else brandDirty.value = value;
    emit('dirty', profileDirty.value || brandDirty.value);
}
const { data, error, fields, loading, saving, load, save } = useRequestState(async () => {
    const response = await props.api.settings(props.agency.id);
    return { data: response };
});
load();
</script>

<template>
    <UiRequestState :error="error" :loading="loading" />
    <UiCard v-if="data">
        <SettingsPanel :data="data.data" :options="data.options" :errors="fields" :busy="saving"
            :can-edit="capabilities.includes('agency.settings.update')" @dirty="reportDirty('profile', $event)"
            @save="input => save(() => api.updateSettings(input, agency.id), () => emit('refresh'))"
            @upload="file => save(() => api.uploadLogo(file, agency.id), () => emit('refresh'))"
            @remove-logo="confirming = true" />
    </UiCard>
    <ConfirmDialog :open="confirming" :working="saving" :message="error || 'Remove the private studio logo?'"
        @confirm="save(() => api.removeLogo(agency.id), () => { confirming = false; emit('refresh'); })" @cancel="confirming = false" />
    <BrandSettings :api="api" :agency="agency" :enabled="enabled" :attendance-preferences="attendancePreferences"
        :editable="capabilities.includes('agency.settings.update')" @dirty="reportDirty('brand', $event)" />
</template>
