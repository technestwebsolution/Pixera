<script setup>
import { useFieldValidation } from './useFieldValidation.js';
import FormError from './FormError.vue';
defineOptions({ inheritAttrs: false });
const props = defineProps({
    required: Boolean,
    id: { type: String, required: true },
    label: { type: String, required: true },
    error: String,
});
const { labelText, message, invalid, changed } = useFieldValidation(props);
const model = defineModel({ type: String, default: '' });
</script>

<template>
    <div class="field">
        <label :for="id">{{ labelText }}</label>
        <textarea
            :id="id"
            v-model="model"
            @invalid="invalid"
            @input="changed"
            :required="required"
            v-bind="$attrs"
            class="ui-textarea"
            :aria-invalid="message ? 'true' : undefined"
            :aria-describedby="message ? id + '-error' : undefined"
        />
        <FormError :id="id + '-error'" :message="message" />
    </div>
</template>
