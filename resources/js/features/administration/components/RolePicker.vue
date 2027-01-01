<script setup>
defineProps({ required: Boolean, roles: Array, disabled: Boolean, error: String });
const selected = defineModel({ type: Array, default: () => [] });
</script>
<template><fieldset class="permission-group" :disabled="disabled"><legend>Agency roles {{ required ? '(Required)' : '(Optional)' }}</legend><label v-for="role in roles.filter(item => item.status === 'active')" :key="role.id" class="check-row"><input v-model="selected" type="checkbox" :value="role.id" />{{ role.name }}</label><p v-if="!roles.length">No assignable roles are available.</p><p v-if="error" class="field-error" role="alert">{{ error }}</p></fieldset></template>
