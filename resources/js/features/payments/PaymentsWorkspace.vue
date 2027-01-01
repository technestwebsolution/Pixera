<script setup>
import UiSelect from '../../components/ui/UiSelect.vue';
import { localDate } from '../../services/studioDate.js';
import UiCard from '../../components/ui/UiCard.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiPageLink from '../../components/ui/UiPageLink.vue';
import UiDataTable from '../../components/ui/UiDataTable.vue';
import UiStatusBadge from '../../components/ui/UiStatusBadge.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import EmptyState from '../../components/ui/EmptyState.vue';
import TextInput from '../../components/ui/TextInput.vue';
import ListPagination from '../../components/ui/ListPagination.vue';

import PaymentSummary from './components/PaymentSummary.vue';
import PaymentHistory from './components/PaymentHistory.vue';
import RecordPaymentDrawer from './components/RecordPaymentDrawer.vue';
import { quotationMoney } from '../quotations/pricing.js';
import { paymentSections, paymentMethods, settlementStatus } from './paymentsPresentation.js';
import { usePaymentsWorkspace } from './usePaymentsWorkspace.js';
const props = defineProps({
    api: Object,
    agency: Object,
    page: { type: String, default: '/payments' },
    enabled: Boolean,
    capabilities: { type: Array, default: () => [] },
});
const emit = defineEmits(['navigate', 'dirty']);
const { fields, data, loading, error, drawer, selectedEvent, selectedClient, search,
    from, to, cutoff, method, section, history, can, load, open } = usePaymentsWorkspace(props);
</script>
<template><section class="settings-form payments-workspace"><UiCard v-if="!enabled"><EmptyState title="Payments unavailable" description="Payments has not been activated for this runtime. Existing financial history is preserved."/></UiCard><template v-else><div class="workforce-toolbar"><p>Client collections, outstanding obligations and private receipts.</p><UiButton v-if="can('record')" @click="open()">Record Payment</UiButton></div><nav class="workforce-tabs" aria-label="Payment sections"><UiPageLink v-for="[key,label] in paymentSections" :key="key" :href="'/payments/'+key" :active="section===key" @navigate="emit('navigate',$event)">{{label}}</UiPageLink></nav>
<UiCard>
    <div class="admin-grid" :class="{ 'payment-history-filters': history }">
        <TextInput id="payments-search" label="Search payments and Events" type="search" v-model="search" maxlength="160" :error="fields.search?.[0]" />
        <TextInput v-if="!history" id="payments-cutoff" :max="localDate(agency.timezone)" :error="fields.cutoff?.[0]" label="Balances as of" type="date" v-model="cutoff" />
        <template v-else>
            <UiSelect id="payments-method" label="Payment method" v-model="method" :error="fields.method?.[0]">
                <option value="">All methods</option>
                <option v-for="[value, label] in paymentMethods" :key="value" :value="value">{{ label }}</option>
            </UiSelect>
            <TextInput id="payments-from" :max="to" :error="fields.from?.[0]" label="Start date" type="date" v-model="from" />
            <TextInput id="payments-to" :min="from" :error="fields.to?.[0]" label="End date" type="date" v-model="to" />
        </template>
    </div>
</UiCard>
<UiRequestState :loading="loading" :error="error"/><UiButton v-if="error" variant="secondary" @click="load()">Retry</UiButton><template v-if="data&&!loading"><PaymentSummary :groups="data.summary" :currency="agency.currency||'INR'"/><p class="muted">Balances are as of {{data.cutoff}} in the studio timezone. Currencies remain separate. Date and method filters apply to payment history. Undated milestones are not automatically overdue.</p><UiCard><PaymentHistory v-if="history" :records="data.records" :api="api" :agency="agency" :capabilities="capabilities" @navigate="emit('navigate',$event)" @page="load" @updated="load()"/><template v-else><EmptyState v-if="!data.records.data.length" title="No financial obligations in this view" description="Confirmed Events with agreed pricing appear here. Adjust the filters or record an existing collection."/><UiDataTable v-else label="Event payment balances"><thead><tr><th>Client / Event</th><th>Event date</th><th>Agreed amount</th><th>Received</th><th>Pending</th><th>Next due</th><th>Overdue</th><th>Status</th><th>Action</th></tr></thead><tbody><tr v-for="row in data.records.data" :key="row.id"><td>{{row.client_name}}<br><UiPageLink v-if="capabilities.includes('projects.view')" :href="'/events/'+row.event_id+'/payments'" @navigate="emit('navigate',$event)">{{row.event_title}}</UiPageLink><span v-else>{{row.event_title}}</span></td><td>{{row.event_date||'Not scheduled'}}</td><td>{{quotationMoney(row.total_minor,row.currency)}}</td><td>{{quotationMoney(row.received_minor,row.currency)}}</td><td>{{quotationMoney(row.pending_minor,row.currency)}}</td><td>{{row.next_due||'No dated unpaid milestone'}}</td><td>{{quotationMoney(row.overdue_minor,row.currency)}}</td><td><UiStatusBadge>{{settlementStatus(row)}}</UiStatusBadge><UiStatusBadge v-if="Number(row.overdue_minor)>0">Overdue</UiStatusBadge></td><td><UiButton v-if="can('record')&&Number(row.pending_minor)>0" variant="secondary" @click="open(row)">Record Payment</UiButton></td></tr></tbody></UiDataTable><ListPagination :meta="data.records" @page="load"/></template></UiCard></template><RecordPaymentDrawer :open="drawer" :event-id="selectedEvent" :client-id="selectedClient" :api="api" :agency="agency" :capabilities="capabilities" @close="drawer=false" @saved="load()" @dirty="emit('dirty',$event)"/></template></section></template>
