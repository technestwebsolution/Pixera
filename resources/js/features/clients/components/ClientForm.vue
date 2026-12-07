<script setup>
import { reactive, watch } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
const props=defineProps({initial:Object,fields:{type:Object,default:()=>({})},busy:Boolean});
const emit=defineEmits(['submit','dirty']);
const form=reactive(Object.fromEntries(['name','phone','city','email','notes'].map(key=>[key,props.initial?.[key]||''])));
watch(form,()=>emit('dirty',true));
function submit(){emit('submit',Object.fromEntries(Object.entries(form).map(([k,v])=>[k,v.trim()||null])));}
</script>
<template><form id="client-form" class="settings-form" @submit.prevent="submit">
<p class="workforce-muted">Sales / Clients</p><h3>Client information</h3>
<TextInput id="client-name" label="Name" v-model="form.name" :error="fields.name?.[0]" required maxlength="150" :disabled="busy" />
<div class="client-form-pair"><TextInput id="client-phone" label="Phone" v-model="form.phone" :error="fields.phone?.[0]" type="tel" maxlength="32" :disabled="busy" /><TextInput id="client-city" label="City" v-model="form.city" :error="fields.city?.[0]" maxlength="120" :disabled="busy" /></div>
<TextInput id="client-email" label="Email" v-model="form.email" :error="fields.email?.[0]" type="email" maxlength="254" :disabled="busy" />
<h3>Notes</h3><UiTextarea id="client-notes" label="Internal client notes" v-model="form.notes" :error="fields.notes?.[0]" maxlength="5000" :disabled="busy" />
</form></template>
