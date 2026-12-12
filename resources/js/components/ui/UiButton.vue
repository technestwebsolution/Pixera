<script setup>
import { useTemplateRef } from 'vue';
import LoadingIndicator from './LoadingIndicator.vue';
defineProps({ loading: Boolean, disabled: Boolean, type: { type: String, default: 'button' }, variant: { type: String, default: 'primary' } });
const button = useTemplateRef('button');
defineExpose({ focus: () => button.value?.focus() });
</script>

<template><button ref="button" :type="type" :disabled="disabled || loading" :aria-busy="loading || undefined" class="button" :class="`button-${variant}`"><LoadingIndicator v-if="loading" /><slot /></button></template>
