<script setup>
import { useFieldValidation } from './useFieldValidation.js';
import FormError from './FormError.vue';
const props = defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    error: { type: String, default: '' },
    disabled: Boolean,
    required: Boolean,
});
const { labelText, message, invalid, changed } = useFieldValidation(props);
const model = defineModel({ default: '' });
</script>
<template>
    <div class="field">
        <label :for="id">{{ labelText }}</label>
        <select
            :id="id"
            v-model="model"
            @invalid="invalid"
            @input="changed"
            :disabled="disabled"
            :required="required"
            :aria-invalid="!!message"
            :aria-describedby="message ? id + '-error' : undefined"
        >
            <slot />
        </select>
        <FormError :id="id + '-error'" :message="message" />
    </div>
</template>
