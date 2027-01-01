<script setup>
import PaymentSummary from '../../payments/components/PaymentSummary.vue';
import PaymentHistory from '../../payments/components/PaymentHistory.vue';
import UiCard from '../../../components/ui/UiCard.vue';import UiPerson from '../../../components/ui/UiPerson.vue';import UiButton from '../../../components/ui/UiButton.vue';import UiPageLink from '../../../components/ui/UiPageLink.vue';import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';import EmptyState from '../../../components/ui/EmptyState.vue';
defineProps({api:Object,agency:Object,client:Object,section:String,related:Object,capabilities:Array});defineEmits(['navigate','section','edit','lifecycle','page']);
const tabs = ['Overview', 'Payments', 'Galleries'];
async function copy(value){try{await navigator.clipboard.writeText(value);}catch{window.prompt('Copy contact',value);}}
</script>
<template><UiCard v-if="client"><div class="workforce-toolbar"><UiPerson :name="client.name" /><UiStatusBadge>{{client.archived_at?'Archived':'Active'}}</UiStatusBadge><div class="admin-actions"><UiButton v-if="!client.archived_at&&capabilities.includes('clients.update')" @click="$emit('edit',client)">Edit client</UiButton><UiButton v-if="capabilities.includes('clients.'+(client.archived_at?'restore':'archive'))" variant="secondary" @click="$emit('lifecycle',client)">{{client.archived_at?'Restore':'Archive'}}</UiButton></div></div><p>{{client.city}}</p>
<div class="admin-actions">
    <UiButton v-if="capabilities.includes('quotations.create')" variant="secondary" @click="$emit('navigate','/quotations/new?client='+client.id)">Create quotation for this client</UiButton>
    <UiButton v-if="capabilities.includes('projects.create')" variant="secondary" @click="$emit('navigate','/events?client='+client.id+'&new=1')">Create Event for this client</UiButton>
</div>
<nav class="workforce-tabs" aria-label="Client profile sections">
    <UiButton v-for="tab in tabs" :key="tab" :aria-pressed="section === tab.toLowerCase()" :variant="section===tab.toLowerCase()?'primary':'secondary'" @click="$emit('section',tab.toLowerCase())">{{tab}}</UiButton>
</nav>
<dl v-if="section==='overview'" class="leads-overview"><div v-for="key in ['name','phone','email','city','notes','created_at','updated_at']" :key="key"><dt>{{key.replaceAll('_',' ')}}</dt><dd class="leads-note">{{client[key]||'—'}} <UiButton v-if="['phone','email'].includes(key)&&client[key]" variant="secondary" @click="copy(client[key])">Copy {{key}}</UiButton></dd></div></dl>
<template v-else-if="section==='payments'&&capabilities.includes('payments.view')&&related"><PaymentSummary :groups="related.summary" :currency="agency?.currency||'INR'"/><UiPageLink :href="'/payments/pending?client_id='+client.id" @navigate="$emit('navigate',$event)">View outstanding Events</UiPageLink><PaymentHistory :records="related.records" :api="api" :agency="agency" :capabilities="capabilities" @navigate="$emit('navigate',$event)" @page="$emit('page',$event)" @updated="$emit('page',1)"/></template>
<EmptyState v-else :title="section+' unavailable'" :description="section==='payments'?'Payments requires financial permission and an activated studio runtime.':'This integration awaits its authoritative module. No operational records are created here.'" />
</UiCard></template>
