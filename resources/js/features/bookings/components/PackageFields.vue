<script setup>
import { computed } from 'vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiRepeatableFields from '../../../components/ui/UiRepeatableFields.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import QuotationPricingEditor from '../../quotations/components/QuotationPricingEditor.vue';
import QuotationServicesEditor from '../../quotations/components/QuotationServicesEditor.vue';
import { calculateQuotation } from '../../quotations/pricing.js';
const definition = defineModel({required:true});
const totals = computed(()=>calculateQuotation(definition.value));
function move(i,d) { definition.value.payments.splice(i+d,0,definition.value.payments.splice(i,1)[0]); }
</script>
<template>
    <p class="muted">Custom package pricing uses Pixera’s quotation calculator. A package catalog is not available. No tax rate is assumed; enter the agreed rate explicitly.</p>
    <UiSelect id="event-currency" v-model="definition.currency" label="Currency"><option v-for="code in ['INR','USD','EUR','GBP','CAD','AUD','AED','JPY','NZD','SGD','CHF','ZAR']" :key="code">{{code}}</option></UiSelect>
    <QuotationServicesEditor :definition="definition" :totals="totals" />
    <QuotationPricingEditor :definition="definition" :totals="totals" />
    <UiSelect id="event-payment-mode" v-model="definition.payment_mode" label="Agreed instalments"><option value="percent">Percentage</option><option value="fixed">Fixed amounts</option></UiSelect>
    <UiRepeatableFields label="Instalments" :items="definition.payments" @add="definition.payments.push({label:'',value:'0',due_date:null,milestone:''})" @remove="definition.payments.splice($event,1)" @move="move"><template #default="{item,index}"><TextInput :id="'instalment-label-'+index" v-model="item.label" label="Instalment label" required/><TextInput :id="'instalment-value-'+index" v-model="item.value" label="Agreed value" inputmode="decimal" required/><TextInput :id="'instalment-date-'+index" v-model="item.due_date" label="Due date" type="date"/></template></UiRepeatableFields>
    <p class="muted">These are agreed instalments. Payment tracking and receipts require the Payments module.</p>
</template>
