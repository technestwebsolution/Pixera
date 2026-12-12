<script setup>
import { ref, watch, onBeforeUnmount, nextTick } from 'vue';
import UiButton from './UiButton.vue';
const props = defineProps({ open: Boolean, message: String, working: Boolean });
const emit = defineEmits(['confirm', 'cancel']);
const dialog = ref(null);
let previous;
watch(() => props.open, async open => { await nextTick(); if (open) { previous = document.activeElement; dialog.value?.showModal(); } else { dialog.value?.close(); previous?.focus(); } });
onBeforeUnmount(() => dialog.value?.close());
</script>
<template><dialog ref="dialog" class="confirmation-dialog" aria-labelledby="confirmation-title" @cancel.prevent="!working && emit('cancel')"><h2 id="confirmation-title">Confirm change</h2><p>{{ message }}</p><div class="admin-actions"><UiButton variant="secondary" :disabled="working" @click="emit('cancel')">Cancel</UiButton><UiButton :loading="working" @click="emit('confirm')">Confirm</UiButton></div></dialog></template>
