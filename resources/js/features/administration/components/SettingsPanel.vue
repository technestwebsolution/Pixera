<script setup>
import { nextTick, reactive, computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiImageUpload from '../../../components/ui/UiImageUpload.vue';
import { validateSettings } from '../administration.js';
const props = defineProps({ data: Object, options: Object, busy: Boolean, errors: Object, canEdit: Boolean });
const emit = defineEmits(['save', 'upload', 'remove-logo', 'dirty']);
const fields = [['name','Studio name'],['contact_email','Contact email'],['phone','Contact phone'],['address_line_1','Address line 1'],['address_line_2','Address line 2'],['city','City'],['region','State / region'],['postal_code','Postal code'],['country','Country']];
const initial = () => Object.fromEntries([...fields.map(([key]) => key), 'timezone'].map(key => [key, props.data[key] || '']));
const form = reactive(initial());
const ownErrors = ref({});
const editingEmail = ref(false);
const dirty = computed(() => JSON.stringify(form) !== JSON.stringify(initial()));
const beforeUnload = event => { if (dirty.value) { event.preventDefault(); event.returnValue = ''; } };
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));
watch(dirty, value => emit('dirty', value), { immediate: true });
onBeforeUnmount(() => emit('dirty', false));
async function startEditingEmail() {
    editingEmail.value = true;
    await nextTick();
    document.getElementById('settings-contact_email')?.focus();
}
function cancelEditingEmail() {
    form.contact_email = initial().contact_email;
    const nextErrors = { ...ownErrors.value };
    delete nextErrors.contact_email;
    ownErrors.value = nextErrors;
    editingEmail.value = false;
}
function resetForm() {
    Object.assign(form, initial());
    ownErrors.value = {};
    editingEmail.value = false;
}
function submit() {
    const previous = initial();
    const changes = Object.fromEntries(Object.entries(form).filter(([key, value]) => value !== previous[key]));
    ownErrors.value = validateSettings(form, props.options);
    if ((editingEmail.value || Object.hasOwn(changes, 'contact_email')) && !form.contact_email?.trim()) ownErrors.value.contact_email = 'Enter a contact email address.';
    if (changes.phone && !/^\+?(?=[0-9 ().-]*[0-9])[0-9 ().-]+$/.test(changes.phone)) ownErrors.value.phone = 'Enter a phone number.';
    if (Object.keys(ownErrors.value).length) return;
    if (typeof changes.contact_email === 'string') changes.contact_email = changes.contact_email.trim().toLowerCase();
    for (const key of Object.keys(changes)) if (key !== 'contact_email' && !changes[key]) changes[key] = null;
    emit('save', changes);
}
const errorFor = key => ownErrors.value[key] || props.errors[key]?.[0] || '';
</script>
<template><form class="admin-form settings-profile-form" @submit.prevent="submit"><section><h3>Studio profile</h3><p>Contact details are separate from your sign-in identity.</p><img v-if="data.logo_url" :src="data.logo_url" alt="Current studio logo" class="studio-logo" /><div v-if="canEdit" class="admin-actions"><UiImageUpload :limit="2" :busy="busy || dirty" label="Upload or replace logo" @file="emit('upload', $event)" /><UiButton v-if="data.logo_url" variant="secondary" :disabled="busy || dirty" @click="emit('remove-logo')">Remove logo</UiButton></div><p v-if="errorFor('logo')" role="alert" class="field-error">{{ errorFor('logo') }}</p></section><p v-if="data.phone?.includes('@')" class="error-callout">The saved contact phone looks like an email address. Update or clear the phone field to correct it.</p><fieldset :disabled="!canEdit || busy" class="admin-grid"><TextInput v-for="[key,label] in fields" :id="'settings-'+key" :key="key" :required="['name', 'contact_email'].includes(key)" v-model="form[key]" :label="label" :type="key === 'contact_email' ? 'email' : key === 'phone' ? 'tel' : 'text'" :maxlength="key === 'name' ? 160 : key === 'contact_email' ? 254 : undefined" :disabled="key === 'contact_email' ? !editingEmail : undefined" :class="key === 'contact_email' && canEdit ? 'field-with-inline-action' : undefined" :error="errorFor(key)"><template v-if="key === 'contact_email' && canEdit" #trailing><button type="button" class="field-inline-action" :aria-label="editingEmail ? 'Cancel editing contact email' : 'Edit contact email'" @click="editingEmail ? cancelEditingEmail() : startEditingEmail()">{{ editingEmail ? 'Cancel' : 'Edit' }}</button></template></TextInput><UiSelect id="settings-timezone" required v-model="form.timezone" label="Timezone" :error="errorFor('timezone')"><option v-for="zone in options.timezones" :key="zone" :value="zone">{{ zone }}</option></UiSelect></fieldset><div v-if="canEdit" class="admin-actions"><UiButton type="submit" :loading="busy" :disabled="!dirty">Save changes</UiButton><UiButton variant="secondary" :disabled="busy" @click="resetForm">Reset</UiButton><span v-if="dirty" role="status">Unsaved changes</span></div></form></template>
