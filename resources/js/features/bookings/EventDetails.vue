<script setup>
import {defineAsyncComponent,ref} from 'vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiPageLink from '../../components/ui/UiPageLink.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import ListPagination from '../../components/ui/ListPagination.vue';
import {sections} from './bookingPresentation.js';
import {useEventDetail} from './useEventDetail.js';
import {quotationMoney} from '../quotations/pricing.js';
const EventPaymentPanel=defineAsyncComponent(()=>import('../payments/components/EventPaymentPanel.vue'));
const Overview=defineAsyncComponent(()=>import('./components/EventOverview.vue'));
const Shoots=defineAsyncComponent(()=>import('./components/EventShoots.vue'));
const Content=defineAsyncComponent(()=>import('./components/EventContent.vue'));
const Documents=defineAsyncComponent(()=>import('./components/EventDocuments.vue'));
const Crew=defineAsyncComponent(()=>import('./components/EventCrew.vue'));
const props=defineProps({api:Object,agency:Object,page:String,capabilities:Array});defineEmits(['navigate','dirty']);
const {route,data,error,fields,loading,saving,load,mutate}=useEventDetail(props);
const target=ref('confirmed'),reason=ref('');
const can=key=>props.capabilities.includes('projects.'+key);
async function transition(){if(!window.confirm('Confirm '+target.value+'? Cancellation releases active shoot reservations and preserves history. Completion does not settle payments.'))return;await mutate('lifecycle',{status:target.value,expected_revision:data.value.project.revision,reason:reason.value||undefined});}
</script>
<template><section class="events-workspace"><nav class="workforce-tabs" aria-label="Event sections"><UiPageLink v-for="section in sections" :key="section" :href="'/events/'+route.id+'/'+section" :active="route.section===section" @navigate="$emit('navigate',$event)">{{section}}</UiPageLink></nav><UiRequestState :loading="loading" :error="error"/><template v-if="data&&!loading"><template v-if="route.section==='overview'"><Overview :fields="fields" :project="data.project" :api="api" :agency="agency" :capabilities="capabilities" :mutate="mutate" :saving="saving" :error="error"/><UiCard><h2>Operational review</h2><p>{{data.review.open_requirements}} open crew requirements · {{data.review.incomplete_shoots}} incomplete shoots · {{data.review.incomplete_deliverables}} incomplete deliverables</p><p>Operational completion does not imply financial settlement. View the Payments tab for authorized financial details.</p><form v-if="can('lifecycle')" @submit.prevent="transition"><UiSelect id="event-next-status" required :error="fields.status?.[0]" v-model="target" label="Lifecycle action"><option v-for="status in ['confirmed','in_progress','post_production','completed','cancelled','draft',...(can('archive')?['archive','restore']:[])]" :key="status">{{status}}</option></UiSelect><TextInput id="event-transition-reason" v-model="reason" label="Reason" :required="['cancelled','draft'].includes(target)" minlength="5" maxlength="500" :error="fields.reason?.[0]"/><UiButton type="submit" :loading="saving">Review and apply</UiButton></form></UiCard></template>
<Shoots :fields="fields" :api="api" v-else-if="route.section==='shoots'" :data="data" :agency="agency" :error="error" :saving="saving" :can-manage="can('events.manage')" :mutate="mutate"/>
<Crew :fields="fields" v-else-if="route.section==='crew'" :data="data" :api="api" :agency="agency" :saving="saving" :can-manage="can('crew.manage')" :mutate="mutate"/>
<Content :fields="fields" :api="api" :agency="agency" :project="route.id" v-else-if="['notes','deliverables'].includes(route.section)" :kind="route.section" :error="error" :data="data" :saving="saving" :can-manage="can(route.section+'.manage')" :mutate="mutate"/>
<Documents :fields="fields" v-else-if="route.section==='documents'" :data="data" :api="api" :agency="agency" :project="route.id" :saving="saving" :mutate="mutate"/>
<EventPaymentPanel v-else-if="route.section==='payments'&&data.tracking_available" :data="data" :event-id="route.id" :api="api" :agency="agency" :capabilities="capabilities" @navigate="$emit('navigate',$event)" @updated="load" @dirty="$emit('dirty',$event)"/>
<UiCard v-else-if="route.section==='payments'"><h2>Agreed pricing</h2><template v-if="data.snapshot"><p>{{data.snapshot.currency}} · {{quotationMoney(data.snapshot.totals.total_minor,data.snapshot.currency)}}</p><dl><template v-for="key in ['subtotal_minor','discount_minor','tax_minor','total_minor']" :key="key"><dt>{{key.replace('_minor','')}}</dt><dd>{{quotationMoney(data.snapshot.totals[key],data.snapshot.currency)}}</dd></template></dl><ul><li v-for="(amount,index) in data.snapshot.totals.instalments" :key="index">{{data.snapshot.definition?.payments?.[index]?.label||data.snapshot.payments?.[index]?.label||'Agreed instalment'}}: {{quotationMoney(amount,data.snapshot.currency)}}</li></ul></template><p v-else>No agreed pricing has been recorded.</p><p>Payment tracking, received amounts, outstanding balances and receipts are unavailable.</p></UiCard>
<UiCard v-else-if="route.section==='activity'"><h2>Activity history</h2><p v-for="event in data.data" :key="event.id">{{event.event}} · {{event.created_at}}</p></UiCard>
<ListPagination v-if="data.current_page" :meta="data" @page="load"/></template></section></template>
