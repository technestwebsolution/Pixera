<script setup>
import {useId} from 'vue';
import FormError from './FormError.vue';
import {useFieldValidation} from './useFieldValidation.js';
const props=defineProps({
        required:Boolean,
        label:String,
        accept:String,
        disabled:Boolean,
        multiple:Boolean,
        error:String
    });
const emit=defineEmits(['select']);
const id=useId();
const {labelText,message,invalid,changed}=useFieldValidation(props);
</script>
<template>
<div class="field">
    <label :for="id">
        {{labelText}}
    </label>
    <input :id="id" type="file" :required="required" @invalid="invalid" @input="changed" :accept="accept" :multiple="multiple" :disabled="disabled" :aria-invalid="message?'true':undefined" :aria-describedby="message?id+'-error':undefined" @change="emit('select', multiple ? Array.from($event.target.files || []) : $event.target.files?.[0])"/>
    <FormError :id="id+'-error'" :message="message"/>
</div>
</template>

