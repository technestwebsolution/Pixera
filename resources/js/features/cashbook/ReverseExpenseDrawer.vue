<script setup>
import {ref,watch} from 'vue';
import UiDrawer from '../../components/ui/UiDrawer.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import {createRequestKey} from '../../services/requestKey.js';
const props=defineProps({row:Object,api:Object,agency:Object});const emit=defineEmits(['close','saved']);
const date=ref(''),reason=ref(''),error=ref(''),saving=ref(false);let key;
watch(()=>props.row,row=>{if(!row)return;key=createRequestKey();reason.value='';error.value='';date.value=new Intl.DateTimeFormat('en-CA',{timeZone:props.agency.timezone||'UTC'}).format(new Date());});
async function save(){if(saving.value)return;saving.value=true;error.value='';try{await props.api.cashbookRequest('expenses/'+props.row.id+'/reverse','POST',{expense_date:date.value,reason:reason.value,request_key:key},props.agency.id);emit('saved');emit('close');}catch(e){error.value=e.message;}finally{saving.value=false;}}
</script>
<template><UiDrawer :open="!!row" title="Reverse expense" :busy="saving" @close="emit('close')"><p>This adds a reversal and preserves the original expense. To correct details, reverse the entry and record its replacement.</p><UiRequestState :error="error"/><form id="reverse-expense" class="settings-form" @submit.prevent="save"><TextInput id="expense-reversal-date" label="Reversal date" type="date" v-model="date" required :disabled="saving"/><UiTextarea id="expense-reversal-reason" label="Reason" v-model="reason" required minlength="5" maxlength="500" :disabled="saving"/></form><template #footer><UiButton form="reverse-expense" type="submit" :loading="saving">Post reversal</UiButton></template></UiDrawer></template>
