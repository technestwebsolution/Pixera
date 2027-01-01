<script setup>
import { onMounted, reactive } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { useRequestState } from '../../../composables/useRequestState.js';;

const props = defineProps({ api: Object, agency: String, editable: Boolean });
const form = reactive({ shift_start: '', shift_end: '', office_location: '' });
async function fetchPreferences() {
    const response = await props.api.settingsRequest('studio', 'GET', undefined, props.agency);
    for (const key of Object.keys(form)) form[key] = response.data[key] || '';
    form.shift_start = form.shift_start.slice(0, 5);
    form.shift_end = form.shift_end.slice(0, 5);
    return response;
}
const { data, error, fields, loading, saving, load, save } = useRequestState(fetchPreferences);
onMounted(load);
function submit() {
    const input = Object.fromEntries(Object.entries(form).map(([key, value]) => [key, value || null]));
    return save(() => props.api.settingsRequest('studio', 'PATCH', { ...input, expected_revision: data.value.revision }, props.agency));
}
</script>

<template>
    <UiCard class="workforce-settings"><h3>Attendance preferences</h3>
        <p class="workforce-muted">Set same-day shift hours and an office label. Location verification is pending.</p>
        <UiRequestState :loading="loading" :error="error" />
        <form v-if="data" class="workforce-form" @submit.prevent="submit">
            <fieldset :disabled="!editable || saving" class="workforce-form">
                <div class="workforce-split">
                    <TextInput id="shift-start" :required="!!form.shift_end" v-model="form.shift_start" type="time" label="Shift start" :error="fields.shift_start?.[0]" />
                    <TextInput id="shift-end" :required="!!form.shift_start" v-model="form.shift_end" type="time" label="Shift end" :error="fields.shift_end?.[0]" />
                </div>
                <TextInput id="office-location" v-model="form.office_location" label="Office location" maxlength="200" :error="fields.office_location?.[0]" />
                <UiButton v-if="editable" :loading="saving" type="submit">Save attendance preferences</UiButton>
            </fieldset>
        </form>
    </UiCard>
</template>
