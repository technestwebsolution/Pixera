<script setup>
import FormError from './FormError.vue';
defineOptions({ inheritAttrs: false });
defineProps({ id: { type: String, required: true }, label: { type: String, required: true }, error: String });
const model = defineModel({ type: String, default: '' });
</script>

<template>
    <div class="field">
        <label :for="id">{{ label }}</label>
        <textarea :id="id" v-model="model" v-bind="$attrs" class="ui-textarea"
            :aria-invalid="error ? 'true' : undefined" :aria-describedby="error ? id + '-error' : undefined" />
        <FormError :id="id + '-error'" :message="error" />
    </div>
</template>
