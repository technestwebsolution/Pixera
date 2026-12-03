<script setup>
import { reactive, computed, onBeforeUnmount, ref } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import { validateSettings } from '../administration.js';
const props = defineProps({ data: Object, options: Object, busy: Boolean, errors: Object, canEdit: Boolean });
const emit = defineEmits(['save', 'upload', 'remove-logo', 'dirty']);
const fields = [['name','Studio name'],['contact_email','Contact email'],['phone','Contact phone'],['address_line_1','Address line 1'],['address_line_2','Address line 2'],['city','City'],['region','State / region'],['postal_code','Postal code'],['country','Country']];
const initial = () => Object.fromEntries([...fields.map(([key]) => key), 'timezone', 'currency'].map(key => [key, props.data[key] || '']));
const form = reactive(initial());
const ownErrors = ref({});
const dirty = computed(() => JSON.stringify(form) !== JSON.stringify(initial()));
const beforeUnload = event => { if (dirty.value) { event.preventDefault(); event.returnValue = ''; } };
window.addEventListener('beforeunload', beforeUnload);
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));
import { watch } from 'vue';
watch(dirty, value => emit('dirty', value), { immediate: true });
onBeforeUnmount(() => emit('dirty', false));
function submit() { ownErrors.value = validateSettings(form, props.options); if (!Object.keys(ownErrors.value).length) emit('save', { ...form, currency: form.currency || null }); }
function upload(event) { const file = event.target.files[0]; if (!file) return; if (file.size > 2097152 || !['image/png','image/jpeg','image/webp'].includes(file.type)) { ownErrors.value.logo = 'Choose a PNG, JPEG or WebP image up to 2 MB.'; return; } emit('upload', file); event.target.value = ''; }
const errorFor = key => ownErrors.value[key] || props.errors[key]?.[0] || '';
</script>
<template><form class="admin-form" @submit.prevent="submit"><section><h2>Studio profile</h2><p>Contact details are separate from your sign-in identity.</p><img v-if="data.logo_url" :src="data.logo_url" alt="Current studio logo" class="studio-logo" /><div v-if="canEdit" class="admin-actions"><label class="button button-secondary">Upload or replace logo<input type="file" accept="image/png,image/jpeg,image/webp" :disabled="busy" class="file-input" @change="upload" /></label><UiButton v-if="data.logo_url" variant="secondary" :disabled="busy" @click="emit('remove-logo')">Remove logo</UiButton></div><p v-if="errorFor('logo')" role="alert" class="field-error">{{ errorFor('logo') }}</p></section><fieldset :disabled="!canEdit || busy" class="admin-grid"><TextInput v-for="[key,label] in fields" :id="'settings-'+key" :key="key" v-model="form[key]" :label="label" :type="key === 'contact_email' ? 'email' : 'text'" :maxlength="key === 'name' ? 160 : undefined" :error="errorFor(key)" /><UiSelect id="settings-timezone" v-model="form.timezone" label="Timezone" :error="errorFor('timezone')"><option v-for="zone in options.timezones" :key="zone" :value="zone">{{ zone }}</option></UiSelect><UiSelect id="settings-currency" v-model="form.currency" label="Currency preference" :error="errorFor('currency')"><option value="">Not selected</option><option v-for="code in options.currencies" :key="code">{{ code }}</option></UiSelect></fieldset><p>Currency is a preference; saving does not convert financial records.</p><div v-if="canEdit" class="admin-actions"><UiButton type="submit" :loading="busy" :disabled="!dirty">Save changes</UiButton><UiButton variant="secondary" :disabled="busy" @click="Object.assign(form,initial()); ownErrors = {}">Reset</UiButton><span v-if="dirty" role="status">Unsaved changes</span></div></form></template>
