<script setup>
import { onBeforeUnmount, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import WatermarkPreview from '../components/WatermarkPreview.vue';
import { useSettingsPreferences } from '../composables/useSettingsPreferences.js';

const props = defineProps({ api: Object, agency: Object, enabled: Boolean, capabilities: Array });
const emit = defineEmits(['dirty']);
const preferences = useSettingsPreferences({ identityApi: props.api, enabled: props.enabled, agency: () => props.agency.id });
const { draft, loaded, loading, saving, dirty, stale, error, fields, load, save } = preferences.forms.watermark;
const positions = ['top-left', 'top-right', 'center', 'bottom-left', 'bottom-right', 'repeated-diagonal'];
watch(dirty, value => emit('dirty', value));
onBeforeUnmount(() => emit('dirty', false));
if (props.enabled) load();
</script>

<template>
    <UiCard><h3>Watermark</h3><p>Save watermark preferences and preview them locally. Delivery enforcement is unavailable.</p>
        <p v-if="!enabled">Preference editing is awaiting Settings activation.</p>
        <UiRequestState :error="error" :loading="loading" />
        <UiButton v-if="stale || (error && !loaded)" variant="secondary" @click="load">Reload preferences</UiButton>
        <form v-if="loaded" class="settings-form" @submit.prevent="save">
            <fieldset class="admin-grid" :disabled="saving || !capabilities.includes('agency.settings.update')">
                <UiSelect id="watermark-mode" label="Mode" v-model="draft.mode" :error="fields.mode?.[0]">
                    <option value="">Select a mode</option><option value="text">Text</option><option value="logo">Studio logo</option>
                </UiSelect>
                <TextInput v-if="draft.mode === 'text'" id="watermark-text" label="Text" v-model="draft.text" maxlength="160" :error="fields.text?.[0]" />
                <UiSelect id="watermark-position" label="Position" v-model="draft.position" :error="fields.position?.[0]">
                    <option value="">Select position</option><option v-for="position in positions" :key="position" :value="position">{{ position.replaceAll('-', ' ') }}</option>
                </UiSelect>
                <TextInput id="watermark-size" label="Size (%)" type="number" min="1" max="100" v-model="draft.size_percent" :error="fields.size_percent?.[0]" />
                <TextInput id="watermark-opacity" label="Opacity (%)" type="number" min="1" max="100" v-model="draft.opacity_percent" :error="fields.opacity_percent?.[0]" />
                <UiSelect id="watermark-colour" label="Colour" v-model="draft.color" :error="fields.color?.[0]">
                    <option value="">Select colour</option><option value="white">White</option><option value="dark">Dark</option>
                </UiSelect>
            </fieldset>
            <UiButton v-if="capabilities.includes('agency.settings.update')" type="submit" :disabled="!dirty || stale" :loading="saving">Save watermark</UiButton>
        </form>
        <WatermarkPreview v-if="loaded" :preferences="draft" :logo-url="agency.logo_url" />
    </UiCard>
</template>
