<script setup>
import {useId} from 'vue';
import FormError from './FormError.vue';
defineProps({
        label:String,
        accept:String,
        disabled:Boolean,
        multiple:Boolean,
        error:String
    });
const emit=defineEmits(['select']);
const id=useId();
</script>
<template>
<div class="field">
    <label :for="id">
        {{label}}
    </label>
    <input :id="id" type="file" :accept="accept" :multiple="multiple" :disabled="disabled" :aria-invalid="error?'true':undefined" :aria-describedby="error?id+'-error':undefined" @change="emit('select', multiple ? Array.from($event.target.files || []) : $event.target.files?.[0])"/>
    <FormError :id="id+'-error'" :message="error"/>
</div>
</template>

