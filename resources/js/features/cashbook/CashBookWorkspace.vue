<script setup>
import {ref,watch,onBeforeUnmount} from 'vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiDataTable from '../../components/ui/UiDataTable.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import EmptyState from '../../components/ui/EmptyState.vue';
import TextInput from '../../components/ui/TextInput.vue';
import ListPagination from '../../components/ui/ListPagination.vue';
import ReverseExpenseDrawer from './ReverseExpenseDrawer.vue';
import ExpenseDrawer from './ExpenseDrawer.vue';
import {quotationMoney} from '../quotations/pricing.js';
import {paymentMethods} from '../payments/paymentsPresentation.js';
const props=defineProps({api:Object,agency:Object,enabled:Boolean,capabilities:{type:Array,default:()=>[]}});
const emit=defineEmits(['dirty']);
const fields=ref({}),data=ref(null),loading=ref(false),error=ref(''),drawer=ref(false),from=ref(''),to=ref(''),method=ref(''),source=ref(''),reverse=ref(null);
let ticket=0,controller;
const can=p=>props.capabilities.includes('cashbook.'+p);
async function load(page=1){
 fields.value={};const id=++ticket;controller?.abort();data.value=null;error.value='';loading.value=false;
 if(!props.enabled||!props.agency?.id||!can('view'))return;
 controller=new AbortController();loading.value=true;
 const query=new URLSearchParams({page});for(const [key,value] of Object.entries({from:from.value,to:to.value,method:method.value,source:source.value}))if(value)query.set(key,value);
 try{const response=await props.api.cashbookRequest('?'+query,'GET',undefined,props.agency.id,controller.signal);if(id===ticket)data.value=response.data;}
 catch(e){if(id===ticket){error.value=e.message;fields.value=e.fields||{};}}finally{if(id===ticket)loading.value=false;}
}
async function download(row){
 try{const blob=await props.api.cashbookBlob('expenses/'+row.id+'/document',props.agency.id);const url=URL.createObjectURL(blob);const link=document.createElement('a');link.href=url;link.download='expense-receipt';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);}catch(e){error.value=e.message;}
}
watch(()=>[props.agency?.id,props.enabled,props.capabilities.join('|')],()=>{drawer.value=false;reverse.value=null;void load();},{immediate:true});
watch([from,to,method,source],()=>void load());
onBeforeUnmount(()=>{ticket++;controller?.abort();});
</script>
<template>
 <section class="settings-form">
  <UiCard v-if="!enabled"><EmptyState title="Cash Book unavailable" description="Cash Book has not been activated for this studio."/></UiCard>
  <template v-else>
   <div class="workforce-toolbar"><p>Recorded collections, refunds and business expenses. Totals show movement, with each currency kept separate.</p><UiButton v-if="can('record')" @click="drawer=true">Record expense</UiButton></div>
   <UiCard><div class="admin-grid"><TextInput id="cashbook-from" label="From" type="date" v-model="from" :error="fields.from?.[0]"/><TextInput id="cashbook-to" label="Through" type="date" v-model="to" :min="from" :error="fields.to?.[0]"/></div></UiCard>
   <UiRequestState :loading="loading" :error="error"/><UiButton v-if="error" variant="secondary" @click="load()">Retry</UiButton>
   <template v-if="data&&!loading"><UiCard v-for="group in data.summary" :key="group.currency"><h2>{{group.currency}} movement</h2><dl class="leads-overview"><div v-for="[key,label] in [['incoming_minor','Incoming'],['outgoing_minor','Outgoing'],['net_minor','Net recorded movement']]" :key="key"><dt>{{label}}</dt><dd>{{quotationMoney(group[key],group.currency)}}</dd></div></dl></UiCard><UiCard><EmptyState v-if="!data.records.data.length" title="No recorded movements" description="Payments and recorded expenses will appear here."/><UiDataTable v-else label="Cash Book movements"><thead><tr><th>Date</th><th>Description</th><th>Source</th><th>Method</th><th>Amount</th><th>Actions</th></tr></thead><tbody><tr v-for="row in data.records.data" :key="row.source+row.id"><td>{{row.movement_date}}</td><td>{{row.description}}</td><td>{{row.kind}} · {{row.category}}</td><td>{{row.method}}</td><td>{{quotationMoney(row.signed_minor,row.currency)}}</td><td><UiButton v-if="row.source==='expense'&&row.kind==='expense'&&!Number(row.reversed)&&can('correct')" variant="secondary" @click="reverse=row">Reverse</UiButton><UiButton v-if="row.source==='expense'&&Number(row.has_document)&&can('documents')" variant="secondary" @click="download(row)">Receipt</UiButton></td></tr></tbody></UiDataTable><ListPagination :meta="data.records" @page="load"/></UiCard></template>
   <ReverseExpenseDrawer :row="reverse" :api="api" :agency="agency" @close="reverse=null" @saved="load()"/>
   <ExpenseDrawer :open="drawer" :api="api" :agency="agency" :capabilities="capabilities" @close="drawer=false" @saved="load()" @dirty="emit('dirty',$event)"/>
  </template>
 </section>
</template>
