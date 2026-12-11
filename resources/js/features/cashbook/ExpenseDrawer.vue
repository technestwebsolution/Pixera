<script setup>
import {ref,watch} from 'vue';
import FinancialEventPicker from '../payments/components/FinancialEventPicker.vue';
import UiDrawer from '../../components/ui/UiDrawer.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import {createRequestKey} from '../../services/requestKey.js';
import {paymentMethods} from '../payments/paymentsPresentation.js';
const props=defineProps({open:Boolean,api:Object,agency:Object,capabilities:{type:Array,default:()=>[]}});const emit=defineEmits(['close','saved','dirty']);
const form=ref({}),saving=ref(false),error=ref(''),proof=ref(null),posted=ref(null);
watch(()=>props.open,open=>{if(!open)return;posted.value=null;proof.value=null;form.value={request_key:createRequestKey(),amount:'',currency:props.agency.currency||'INR',method:'cash',category:'office',payee:'',notes:'',expense_date:new Intl.DateTimeFormat('en-CA',{timeZone:props.agency.timezone||'UTC'}).format(new Date())};error.value='';emit('dirty',false);});
function close(){if(saving.value)return;if(!posted.value&&form.value.amount&&!window.confirm('Discard this unposted expense?'))return;emit('dirty',false);if(posted.value)emit('saved');emit('close');}
async function save(){
 if(saving.value)return;saving.value=true;error.value='';
 try{
  if(!posted.value){const response=await props.api.cashbookRequest('expenses','POST',form.value,props.agency.id);posted.value=response.data.id;emit('dirty',false);}
  if(proof.value){const body=new FormData();body.append('file',proof.value);await props.api.cashbookRequest('expenses/'+posted.value+'/document','POST',body,props.agency.id);}
  emit('saved');emit('close');
 }catch(e){error.value=(posted.value?'Expense is posted. Retry only the receipt upload. ':'')+e.message;}finally{saving.value=false;}
}
</script>
<template><UiDrawer :open="open" title="Record expense" :busy="saving" @close="close"><UiRequestState :error="error"/><form id="expense-form" class="settings-form" @submit.prevent="save" @input="emit('dirty',true)"><fieldset :disabled="saving||!!posted"><legend>Expense details</legend><FinancialEventPicker v-if="capabilities.includes('projects.view')" v-model="form.event_id" :api="api" :agency="agency" operational/><TextInput id="expense-payee" label="Paid to" v-model="form.payee" maxlength="200" required/><TextInput id="expense-amount" label="Amount" v-model="form.amount" inputmode="decimal" required/><TextInput id="expense-currency" label="Currency" v-model="form.currency" maxlength="3" required/><TextInput id="expense-date" label="Expense date" v-model="form.expense_date" type="date" required/><UiSelect id="expense-method" label="Method" v-model="form.method"><option v-for="[key,label] in paymentMethods" :key="key" :value="key">{{label}}</option></UiSelect><UiSelect id="expense-category" label="Category" v-model="form.category"><option v-for="value in ['travel','employee','equipment','editing','album','marketing','office','other']" :key="value" :value="value">{{value}}</option></UiSelect><UiTextarea id="expense-notes" label="Notes" v-model="form.notes" maxlength="5000"/></fieldset><label v-if="capabilities.includes('cashbook.documents')" class="field-label">Private receipt (PDF, JPG or PNG, up to 10 MB)<input type="file" accept="application/pdf,image/jpeg,image/png" :disabled="saving" @change="proof=$event.target.files[0]||null"/></label></form><template #footer><UiButton variant="secondary" :disabled="saving" @click="close">Cancel</UiButton><UiButton form="expense-form" type="submit" :loading="saving">{{posted?'Retry receipt upload':'Post expense'}}</UiButton></template></UiDrawer></template>
