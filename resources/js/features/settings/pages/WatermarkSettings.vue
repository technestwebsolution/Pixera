<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiImageUpload from '../../../components/ui/UiImageUpload.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import WatermarkPreview from '../components/WatermarkPreview.vue';
import { WATERMARK_FONT_STYLES } from '../watermarkPreview.js';
import { useSettingsPreferences } from '../composables/useSettingsPreferences.js';

const props = defineProps({ api: Object, agency: Object, enabled: Boolean, capabilities: Array });
const emit = defineEmits(['dirty', 'refresh']);
const preferences = useSettingsPreferences({ identityApi: props.api, enabled: props.enabled, agency: () => props.agency.id });
const { draft, loaded, loading, saving, dirty, stale, error, fields, load, save } = preferences.forms.watermark;
const positions = ['top-left', 'top-right', 'center', 'bottom-left', 'bottom-right', 'repeated-diagonal'];
const uploadedLogoUrl = ref('');
const logoUploading = ref(false);
const logoError = ref('');
const logoNotice = ref('');

const currentLogoUrl = computed(() => uploadedLogoUrl.value || props.agency?.logo_url || '');
const canUpdate = computed(() => props.capabilities.includes('agency.settings.update'));

watch(() => props.agency?.id, () => { uploadedLogoUrl.value = ''; logoError.value = ''; logoNotice.value = ''; });
watch(() => props.agency?.logo_url, (next) => { if (next) uploadedLogoUrl.value = next; });
watch(() => draft.value.mode, (mode) => {
    if (mode === 'text' && !draft.value.font_style) {
        draft.value.font_style = 'sans';
    }
});
watch(dirty, value => emit('dirty', value));
onBeforeUnmount(() => emit('dirty', false));
if (props.enabled) load();

async function uploadLogo(file) {
    if (!canUpdate.value || logoUploading.value) return;
    logoUploading.value = true;
    logoError.value = '';
    logoNotice.value = '';
    try {
        await props.api.uploadLogo(file, props.agency.id);
        const settingsRes = await props.api.settings(props.agency.id);
        uploadedLogoUrl.value = settingsRes?.data?.logo_url || '';
        if (fields.value.mode) {
            const next = { ...fields.value };
            delete next.mode;
            fields.value = next;
        }
        logoNotice.value = 'Studio logo uploaded.';
        emit('refresh');
    } catch (failure) {
        logoError.value = failure?.fields?.logo?.[0] || failure?.message || 'Unable to upload studio logo.';
    } finally {
        logoUploading.value = false;
    }
}
</script>

<template>
    <UiCard><h3>Watermark</h3><p>Save watermark preferences and preview them locally. Delivery enforcement is unavailable.</p>
        <p v-if="!enabled">Preference editing is awaiting Settings activation.</p>
        <UiRequestState :error="error" :loading="loading" />
        <p v-if="logoNotice" role="status" class="success-callout">{{ logoNotice }}</p>
        <p v-if="logoError" role="alert" class="error-callout">{{ logoError }}</p>
        <UiButton v-if="stale || (error && !loaded)" variant="secondary" @click="load">Reload preferences</UiButton>
        <form v-if="loaded" class="settings-form" @submit.prevent="save">
            <fieldset class="admin-grid" :disabled="saving || !canUpdate">
                <UiSelect required id="watermark-mode" label="Mode" v-model="draft.mode" :error="fields.mode?.[0]">
                    <option value="">Select a mode</option><option value="text">Text</option><option value="logo">Studio logo</option>
                </UiSelect>
                <TextInput required v-if="draft.mode === 'text'" id="watermark-text" label="Text" v-model="draft.text" maxlength="160" :error="fields.text?.[0]" />
                <UiSelect required v-if="draft.mode === 'text'" id="watermark-font-style" label="Font style" v-model="draft.font_style" :error="fields.font_style?.[0]">
                    <option v-for="font in WATERMARK_FONT_STYLES" :key="font.value" :value="font.value">{{ font.label }}</option>
                </UiSelect>
                <UiSelect required id="watermark-position" label="Position" v-model="draft.position" :error="fields.position?.[0]">
                    <option value="">Select position</option><option v-for="position in positions" :key="position" :value="position">{{ position.replaceAll('-', ' ') }}</option>
                </UiSelect>
                <TextInput required id="watermark-size" label="Size (%)" type="number" min="1" max="100" v-model="draft.size_percent" :error="fields.size_percent?.[0]" />
                <TextInput required id="watermark-opacity" label="Opacity (%)" type="number" min="1" max="100" v-model="draft.opacity_percent" :error="fields.opacity_percent?.[0]" />
                <UiSelect required id="watermark-colour" label="Colour" v-model="draft.color" :error="fields.color?.[0]">
                    <option value="">Select colour</option><option value="white">White</option><option value="dark">Dark</option>
                </UiSelect>
            </fieldset>
            <section v-if="draft.mode === 'logo'" class="watermark-logo-upload">
                <h4>Studio logo</h4>
                <img v-if="currentLogoUrl" :src="currentLogoUrl" alt="Current studio logo" class="studio-logo" />
                <p v-else class="gallery-meta-line">No studio logo uploaded yet. Upload one to use logo watermark mode.</p>
                <div v-if="canUpdate" class="admin-actions">
                    <UiImageUpload :limit="2" :busy="logoUploading || saving" :label="currentLogoUrl ? 'Replace studio logo' : 'Upload studio logo'" @file="uploadLogo" />
                </div>
            </section>
            <UiButton v-if="canUpdate" type="submit" :disabled="!dirty || stale" :loading="saving">Save watermark</UiButton>
        </form>
        <WatermarkPreview v-if="loaded" :preferences="draft" :logo-url="currentLogoUrl" />
    </UiCard>
</template>
