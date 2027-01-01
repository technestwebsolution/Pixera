<script setup>
import { computed } from 'vue';
import UiRepeatableFields from '../../../components/ui/UiRepeatableFields.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import QuotationPricingEditor from '../../quotations/components/QuotationPricingEditor.vue';
import QuotationServicesEditor from '../../quotations/components/QuotationServicesEditor.vue';
import { calculateQuotation } from '../../quotations/pricing.js';
defineProps({fields:{type:Object,default:()=>({})}});
const definition = defineModel({required:true});
const totals = computed(()=>calculateQuotation(definition.value));
function move(i,d) { definition.value.payments.splice(i+d,0,definition.value.payments.splice(i,1)[0]); }
</script>
<template>
    <p class="muted">Custom package pricing uses Pixera’s quotation calculator. A package catalog is not available. No tax rate is assumed; enter the agreed rate explicitly.</p>
    <QuotationServicesEditor :fields="fields" :definition="definition" :totals="totals" />
    <QuotationPricingEditor :fields="fields" :definition="definition" :totals="totals" />
</template>
