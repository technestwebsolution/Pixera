<script setup>
import UiCard from '../../../components/ui/UiCard.vue';
import { financialAmount } from '../paymentsPresentation.js';
defineProps({groups:{type:Array,default:()=>[]},currency:{type:String,default:'INR'}});
const metrics=[['booking_minor','Total Booking Value'],['received_minor','Total Received'],['pending_minor','Total Pending'],['overdue_minor','Overdue Amount']];
</script>
<template><div class="client-summary payment-summary"><UiCard v-for="[key,label] in metrics" :key="key"><p>{{label}}</p><strong>{{financialAmount(groups,key,currency)}}</strong></UiCard></div></template>
