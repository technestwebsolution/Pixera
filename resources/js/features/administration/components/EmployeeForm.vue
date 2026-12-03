<script setup>
import { reactive, ref } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import RolePicker from './RolePicker.vue';
import { validateEmployee } from '../administration.js';
const props = defineProps({ roles: Array, busy: Boolean, errors: Object, invitation: Boolean, employee: Object, canAssign: Boolean, canEdit: { type: Boolean, default: true } });
const emit = defineEmits(['save','cancel']);
const form = reactive(props.employee ? { display_name: props.employee.name, contact_phone: props.employee.contact_phone || '', role_ids: props.employee.roles.map(role => role.id) } : { full_name:'', email:'', phone:'', role_ids:[] });
const own = ref({});
const fieldError = key => own.value[key] || props.errors[key]?.[0] || '';
function submit() { own.value = props.employee ? {} : validateEmployee(form); if (!Object.keys(own.value).length) { const payload = { ...form }; if (props.employee && !props.canAssign) delete payload.role_ids; emit('save',payload); } }
</script>
<template><form class="admin-form" @submit.prevent="submit"><h2>{{ employee ? 'Edit agency membership' : invitation ? 'Invite employee' : 'Add employee' }}</h2><p v-if="employee">{{ employee.email }} · {{ employee.status }} · {{ employee.onboarding_status }}</p><p v-if="!employee">New identities remain pending until approved activation. Existing identities receive an invitation without being attached automatically. Delivery is simulated.</p><fieldset :disabled="busy || !canEdit" class="admin-grid"><template v-if="employee"><TextInput id="employee-display" v-model="form.display_name" label="Agency display name" :error="fieldError('display_name')" /><TextInput id="employee-contact" v-model="form.contact_phone" label="Agency contact phone" :error="fieldError('contact_phone')" /></template><template v-else><TextInput id="employee-name" v-model="form.full_name" label="Full name" required maxlength="160" :error="fieldError('full_name')" /><TextInput id="employee-email" v-model="form.email" label="Email address" type="email" required maxlength="254" :error="fieldError('email')" /><TextInput id="employee-phone" v-model="form.phone" label="Phone (optional)" maxlength="32" :error="fieldError('phone')" /></template></fieldset><RolePicker v-if="canAssign" v-model="form.role_ids" :roles="roles" :disabled="busy || !canEdit" :error="fieldError('role_ids')" /><div class="admin-actions"><UiButton v-if="canEdit" type="submit" :loading="busy">{{ employee ? 'Save membership' : invitation ? 'Create invitation' : 'Create pending employee' }}</UiButton><UiButton variant="secondary" :disabled="busy" @click="emit('cancel')">Cancel</UiButton></div></form></template>
