<script setup>
import { watch, onBeforeUnmount } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { useSettingsPreferences } from '../composables/useSettingsPreferences.js';
import { notificationTopics } from '../settingsCatalog.js';

const props = defineProps({ api: Object, agency: Object, enabled: Boolean });
const emit = defineEmits(['dirty']);
const preferences = useSettingsPreferences({ identityApi: props.api, enabled: props.enabled, agency: () => props.agency.id });
const { draft, loaded, loading, saving, dirty, stale, error, fields, load, save } = preferences.forms.notifications;
const topics = [...notificationTopics, 'quiet_hours_enabled'];
const label = key => key === 'quiet_hours_enabled' ? 'Quiet hours' : key.replaceAll('_', ' ').replace(/^./, c => c.toUpperCase());
function setValue(key, value) { draft.value[key] = value === '' ? null : value === 'yes'; }
watch(dirty, value => emit('dirty', value));
onBeforeUnmount(() => emit('dirty', false));
if (props.enabled) load();
</script>

<template>
    <UiCard><h3>Notifications</h3>
        <p>These are your personal preferences. Delivery and push notifications are unavailable. Security notices remain enabled.</p>
        <p v-if="!enabled">Preference editing is awaiting Settings activation.</p>
        <UiRequestState :loading="loading" :error="error" />
        <UiButton v-if="stale || (error && !loaded)" variant="secondary" @click="load">Reload preferences</UiButton>
        <form v-if="loaded" class="settings-form" @submit.prevent="save">
            <fieldset class="admin-grid" :disabled="saving">
                <UiSelect v-for="key in topics" :required="key === 'quiet_hours_enabled'" :key="key" :id="'notification-' + key" :label="label(key)"
                    :model-value="draft[key] == null ? '' : draft[key] ? 'yes' : 'no'" @update:model-value="setValue(key, $event)" :error="fields[key]?.[0]">
                    <option value="" :disabled="key === 'quiet_hours_enabled'">Not set</option><option value="yes">On</option><option value="no">Off</option>
                </UiSelect>
                <template v-if="draft.quiet_hours_enabled">
                    <TextInput required id="quiet-start" type="time" label="Quiet hours start" v-model="draft.quiet_start" :error="fields.quiet_start?.[0]" />
                    <TextInput required id="quiet-end" type="time" label="Quiet hours end" v-model="draft.quiet_end" :error="fields.quiet_end?.[0]" />
                    <TextInput required id="quiet-zone" label="Timezone (e.g. Asia/Kolkata)" v-model="draft.timezone" :error="fields.timezone?.[0]" />
                </template>
            </fieldset>
            <UiButton type="submit" :loading="saving" :disabled="!dirty || stale || draft.quiet_hours_enabled == null">Save preferences</UiButton>
        </form>
    </UiCard>
</template>
