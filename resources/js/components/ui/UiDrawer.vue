<script setup>
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import UiButton from './UiButton.vue';
import { focusFirstError } from './useFieldValidation.js';
const props = defineProps({ open: Boolean, title: String, busy: Boolean });
const emit = defineEmits(['close']);
const dialog = ref(null);
const titleId = useId();
let previous;
watch(() => props.open, async open => {
    await nextTick();
    if (open) { previous = document.activeElement; dialog.value?.showModal(); }
    else { dialog.value?.close(); previous?.focus(); }
}, { immediate: true });
watch(() => props.busy, busy => {
    if (!busy && props.open) focusFirstError(dialog.value);
}, { flush: 'post' });
onBeforeUnmount(() => dialog.value?.close());
</script>

<template>
    <dialog ref="dialog" class="ui-drawer" :aria-labelledby="titleId" @cancel.prevent="!busy && emit('close')">
        <header class="workforce-toolbar"><h2 :id="titleId">{{ title }}</h2><UiButton variant="secondary" :disabled="busy" @click="emit('close')">Close</UiButton></header>
        <div class="ui-drawer-body"><slot /></div>
        <footer class="ui-drawer-footer"><slot name="footer" /></footer>
    </dialog>
</template>
