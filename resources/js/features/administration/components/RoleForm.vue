<script setup>
import { reactive, computed } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import { toggleGroup } from '../administration.js';
const props = defineProps({ role: Object, permissions: Array, capabilities: Array, busy: Boolean, errors: Object });
const emit = defineEmits(['save','cancel']);
const form = reactive({ name: props.role?.name || '', description: props.role?.description || '', status: props.role?.status || 'active', permission_keys: [...(props.role?.permission_keys || [])] });
const groups = computed(() => props.permissions.reduce((groups,item) => { (groups[item.group] ||= []).push(item); return groups; }, {}));
function submit() { emit('save', { ...form }); }
</script>
<template><form class="admin-form" @submit.prevent="submit"><h2>{{ role ? 'Edit role' : 'Create role' }}</h2><fieldset :disabled="busy" class="admin-grid"><TextInput id="role-name" v-model="form.name" label="Role name" required maxlength="100" :error="errors.name?.[0]" /><TextInput id="role-description" v-model="form.description" label="Description" maxlength="255" :error="errors.description?.[0]" /><UiSelect v-if="role" id="role-status" :error="errors?.status?.[0]" v-model="form.status" label="Status"><option value="active">Active</option><option value="inactive">Inactive</option></UiSelect></fieldset><p>{{ form.permission_keys.length }} permissions selected. You can delegate only capabilities you currently hold.</p><fieldset v-for="(items,group) in groups" :key="group" class="permission-group" :disabled="busy"><legend>{{ group }} (Optional)</legend><UiButton variant="secondary" @click="form.permission_keys = toggleGroup(form.permission_keys, items.filter(item => capabilities.includes(item.key)).map(item => item.key))">Toggle group</UiButton><label v-for="item in items" :key="item.key" class="check-row"><input v-model="form.permission_keys" type="checkbox" :value="item.key" :disabled="!capabilities.includes(item.key)" />{{ item.label }}</label></fieldset><p v-if="errors.permission_keys" class="field-error" role="alert">{{ errors.permission_keys[0] }}</p><div class="admin-actions"><UiButton type="submit" :loading="busy">Save role</UiButton><UiButton variant="secondary" :disabled="busy" @click="emit('cancel')">Cancel</UiButton></div></form></template>
