<script setup>
import { ref, useTemplateRef } from 'vue';
import TextInput from './TextInput.vue';
import AppIcon from './AppIcon.vue';
import UiButton from './UiButton.vue';
defineOptions({ inheritAttrs: false });
defineProps({ id: { type: String, required: true }, label: { type: String, default: 'Password' }, error: { type: String, default: '' } });
const model = defineModel({ type: String, default: '' });
const visible = ref(false);
const input = useTemplateRef('input');
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <TextInput :id="id" ref="input" v-model="model" :label="label" :error="error" :type="visible ? 'text' : 'password'" class="password-field" autocomplete="current-password" v-bind="$attrs"><template #trailing><UiButton variant="icon" class="visibility-toggle" :aria-label="visible ? 'Hide password' : 'Show password'" :aria-pressed="visible" :aria-controls="id" @click="visible = !visible"><AppIcon :name="visible ? 'eyeOff' : 'eye'" /></UiButton></template></TextInput>
</template>
