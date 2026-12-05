<script setup>
import { useTemplateRef } from 'vue';
import FormError from './FormError.vue';
defineOptions({ inheritAttrs: false });
defineProps({ id: { type: String, required: true }, label: { type: String, required: true }, error: { type: String, default: '' }, type: { type: String, default: 'text' } });
const model = defineModel({ type: String, default: '' });
const input = useTemplateRef('input');
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="field"><label :for="id">{{ label }}</label><div class="input-wrap"><input :id="id" ref="input" v-model="model" v-bind="$attrs" :type="type" :aria-invalid="error ? 'true' : undefined" :aria-describedby="error ? `${id}-error` : undefined" :class="{ 'has-error': error }" /><slot name="trailing" /></div><FormError :id="`${id}-error`" :message="error" /></div>
</template>
