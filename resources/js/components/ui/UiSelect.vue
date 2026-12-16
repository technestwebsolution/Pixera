<script setup>
import FormError from './FormError.vue';
defineProps({ id: { type: String, required: true }, label: { type: String, required: true }, error: { type: String, default: '' }, disabled: Boolean, required: Boolean });
const model = defineModel({ default: '' });
</script>
<template><div class="field"><label :for="id">{{ label }}</label><select :id="id" v-model="model" :disabled="disabled" :required="required" :aria-invalid="!!error" :aria-describedby="error ? id + '-error' : undefined"><slot /></select><FormError :id="id + '-error'" :message="error" /></div></template>
