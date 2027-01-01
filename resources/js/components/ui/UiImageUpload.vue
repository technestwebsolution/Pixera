<script setup>
import { ref } from 'vue';
import UiButton from './UiButton.vue';
const props = defineProps({ label: String, limit: Number, busy: Boolean });
const emit = defineEmits(['file']);
const input = ref(null);
const error = ref('');
function choose(event) {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file) return;
    const valid = ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) && file.size <= props.limit * 1024 * 1024;
    error.value = valid ? '' : `Choose a JPEG, PNG or WebP image up to ${props.limit} MB.`;
    if (valid) emit('file', file);
}
</script>

<template>
    <input ref="input" type="file" hidden accept="image/jpeg,image/png,image/webp" @change="choose">
    <UiButton variant="secondary" :disabled="busy" @click="input.click()">{{ label }} (Optional)</UiButton>
    <p v-if="error" role="alert" class="field-error">{{ error }}</p>
</template>
