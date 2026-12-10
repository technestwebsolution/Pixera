<script setup>
import {ref} from 'vue';
import UiDrawer from '../../../components/ui/UiDrawer.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import ClientForm from '../../clients/components/ClientForm.vue';
import {leadRequestKey} from '../../leads/format.js';
const props=defineProps({open:Boolean,api:Object,agency:Object});const emit=defineEmits(['close','created']);
const busy=ref(false),error=ref(''),fields=ref({}),pending=ref(null);let key=leadRequestKey();
async function save(input,reviewed=false){if(busy.value)return;busy.value=true;error.value='';fields.value={};try{const r=await props.api.clientsRequest('','POST',{...input,request_key:key,...(reviewed?{duplicate_reviewed:true}:{})},props.agency.id);emit('created',r.data);key=leadRequestKey();pending.value=null;}catch(e){error.value=e.message;fields.value=e.errors||{};if(fields.value.duplicate_reviewed)pending.value=input;}finally{busy.value=false;}}
</script>
<template><UiDrawer :open="open" title="New client" :busy="busy" @close="emit('close')"><UiRequestState :error="error"/><ClientForm v-if="open" :fields="fields" :busy="busy" @submit="save"/><p v-if="pending" role="alert">A possible duplicate exists. Review existing clients before confirming a separate record.</p><UiButton v-if="pending" variant="secondary" @click="save(pending,true)">I reviewed matching clients; create separately</UiButton><template #footer><UiButton form="client-form" type="submit" :loading="busy">Save client</UiButton></template></UiDrawer></template>
