<script setup>
import { reactive, computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiImageUpload from '../../../components/ui/UiImageUpload.vue';
import { validateSettings } from '../administration.js';
const props = defineProps({ data: Object, options: Object, busy: Boolean, errors: Object, canEdit: Boolean });
const emit = defineEmits(['save', 'upload', 'remove-logo', 'dirty']);
const fields = [['name','Studio name'],['contact_email','Contact email'],['phone','Contact phone'],['address_line_1','Address line 1'],['address_line_2','Address line 2'],['city','City'],['region','State / region'],['postal_code','Postal code'],['country','Country']];
const initial = () => Object.fromEntries([...fields.map(([key]) => key), 'timezone', 'currency'].map(key => [key, props.data[key] || '']));
const form = reactive(initial());
const ownErrors = ref({});
const dirty = computed(() => JSON.stringify(form) !== JSON.stringify(initial()));
const beforeUnload = event => { if (dirty.value) { event.preventDefault(); event.returnValue = ''; } };
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));
watch(dirty, value => emit('dirty', value), { immediate: true });
onBeforeUnmount(() => emit('dirty', false));
function submit() {
    const previous = initial();
    const changes = Object.fromEntries(Object.entries(form).filter(([key, value]) => value !== previous[key]));
    ownErrors.value = validateSettings(form, props.options);
    if (changes.phone && !/^\+?(?=[0-9 ().-]*[0-9])[0-9 ().-]+$/.test(changes.phone)) ownErrors.value.phone = 'Enter a phone number.';
    if (Object.keys(ownErrors.value).length) return;
    for (const key of Object.keys(changes)) if (!changes[key]) changes[key] = null;
    emit('save', changes);
}
const errorFor = key => ownErrors.value[key] || props.errors[key]?.[0] || '';
</script>
<template><form class="admin-form settings-profile-form" @submit.prevent="submit"><section><h3>Studio profile</h3><p>Contact details are separate from your sign-in identity.</p><img v-if="data.logo_url" :src="data.logo_url" alt="Current studio logo" class="studio-logo" /><div v-if="canEdit" class="admin-actions"><UiImageUpload :limit="2" :busy="busy || dirty" label="Upload or replace logo" @file="emit('upload', $event)" /><UiButton v-if="data.logo_url" variant="secondary" :disabled="busy || dirty" @click="emit('remove-logo')">Remove logo</UiButton></div><p v-if="errorFor('logo')" role="alert" class="field-error">{{ errorFor('logo') }}</p></section><p v-if="data.phone?.includes('@')" class="error-callout">The saved contact phone looks like an email address. Update or clear the phone field to correct it.</p><fieldset :disabled="!canEdit || busy" class="admin-grid"><TextInput v-for="[key,label] in fields" :id="'settings-'+key" :key="key" v-model="form[key]" :label="label" :type="key === 'contact_email' ? 'email' : key === 'phone' ? 'tel' : 'text'" :maxlength="key === 'name' ? 160 : undefined" :error="errorFor(key)" /><UiSelect id="settings-timezone" v-model="form.timezone" label="Timezone" :error="errorFor('timezone')"><option v-for="zone in options.timezones" :key="zone" :value="zone">{{ zone }}</option></UiSelect><UiSelect id="settings-currency" v-model="form.currency" label="Currency preference" :error="errorFor('currency')"><option value="">Not selected</option><option v-for="code in options.currencies" :key="code">{{ code }}</option></UiSelect></fieldset><p>Currency is a preference; saving does not convert financial records.</p><div v-if="canEdit" class="admin-actions"><UiButton type="submit" :loading="busy" :disabled="!dirty">Save changes</UiButton><UiButton variant="secondary" :disabled="busy" @click="Object.assign(form,initial()); ownErrors = {}">Reset</UiButton><span v-if="dirty" role="status">Unsaved changes</span></div></form></template>
