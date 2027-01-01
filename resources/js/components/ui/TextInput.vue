<script setup>
import { useTemplateRef } from 'vue';
import { useFieldValidation } from './useFieldValidation.js';
import FormError from './FormError.vue';
defineOptions({ inheritAttrs: false });
const props = defineProps({
    required: Boolean,
    id: { type: String, required: true },
    label: { type: String, required: true },
    error: { type: String, default: '' },
    type: { type: String, default: 'text' },
});
const { labelText, message, invalid, changed } = useFieldValidation(props);
const model = defineModel({ type: String, default: '' });
const input = useTemplateRef('input');
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="field">
        <label :for="id">{{ labelText }}</label>
        <div class="input-wrap">
            <input
                :id="id"
                ref="input"
                v-model="model"
                @invalid="invalid"
                @input="changed"
                :required="required"
                v-bind="$attrs"
                :type="type"
                :aria-invalid="message ? 'true' : undefined"
                :aria-describedby="message ? `${id}-error` : undefined"
                :class="{ 'has-error': message }"
            /><slot name="trailing" />
        </div>
        <FormError :id="`${id}-error`" :message="message" />
    </div>
</template>
