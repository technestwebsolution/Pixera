<script setup>
import { localDate } from '../../services/studioDate.js';
import ClientPicker from '../clients/components/ClientPicker.vue';
import { defineAsyncComponent } from 'vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiDrawer from '../../components/ui/UiDrawer.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import UiPageLink from '../../components/ui/UiPageLink.vue';
import UiDataTable from '../../components/ui/UiDataTable.vue';
import ListPagination from '../../components/ui/ListPagination.vue';
import EmptyState from '../../components/ui/EmptyState.vue';
import LeadForm from './components/LeadForm.vue';
import LeadFilters from './components/LeadFilters.vue';
import LeadsSummary from './components/LeadsSummary.vue';
import { useLeadsWorkspace } from './composables/useLeadsWorkspace.js';
import { stages, label, followStatus } from './format.js';

const Board = defineAsyncComponent(() => import('./components/LeadsBoard.vue'));
const Table = defineAsyncComponent(() => import('./components/LeadsTable.vue'));
const Details = defineAsyncComponent(() => import('./components/LeadDetails.vue'));
const props = defineProps({ page: String, api: Object, agency: Object, capabilities: Array });
const emit = defineEmits(['navigate', 'dirty']);
const { conversion, data, summary, loading, error, fields, saving, options, drawer, editing, formDirty, duplicates, action, actionLead, actionStage, actionReason, actionDate, actionTime, notice, search, path, query, detail, follows, view, can, navigateQuery, load, lookups, openForm, closeForm, dirty, saveForm, openAction, commitAction, openLead, move, more, createKey } = useLeadsWorkspace(props, emit);
</script>

<template>
    <div class="leads-workspace">
        <header class="workforce-toolbar"><p>Manage enquiries, pipeline stages and follow-ups.</p>
            <UiButton v-if="!detail && !(drawer && editing) && can('create')" @click="openForm()">New lead</UiButton>
        </header>
        <nav class="workforce-tabs" aria-label="Leads navigation">
            <UiPageLink href="/leads" :active="!follows && !detail" @navigate="emit('navigate', $event)">Pipeline</UiPageLink>
            <UiPageLink href="/leads/follow-ups" :active="follows" @navigate="emit('navigate', $event)">Follow-ups</UiPageLink>
        </nav>
        <p v-if="notice" role="status" class="success-callout">{{ notice }}</p>
        <UiRequestState :loading="loading" :error="error" />
        <UiButton v-if="error && !drawer && !action" variant="secondary" @click="load">Reload</UiButton>
        <template v-if="!detail">
            <LeadsSummary :summary="summary" />
            <UiCard v-if="!follows">
                <div class="workforce-toolbar">
                    <TextInput id="leads-search" label="Search leads" v-model="search" type="search" maxlength="160" />
                    <div class="admin-actions">
                        <LeadFilters :value="query" :busy="loading" :options="options" @options="!options && lookups()" @apply="navigateQuery({ ...$event, view }, true)" />
                        <div class="admin-actions" role="group" aria-label="Pipeline view">
                            <UiButton v-for="mode in ['board','table']" :key="mode" :variant="view === mode ? 'primary' : 'secondary'" :aria-pressed="view === mode" @click="navigateQuery({ view: mode, page: 1 })">{{ label(mode) }}</UiButton>
                        </div>
                    </div>
                </div>
                <nav class="workforce-tabs" aria-label="Lead stages">
                    <UiButton v-for="stage in ['', ...stages]" :key="stage" variant="secondary" class="lead-stage-filter" :aria-pressed="(query.stage || '') === stage" @click="navigateQuery({ stage, page: 1 })">{{ stage ? label(stage) : 'All' }}</UiButton>
                </nav>
            </UiCard>
            <nav v-else class="workforce-tabs" aria-label="Follow-up filters">
                <UiButton v-for="status in ['today','upcoming','overdue','completed','cancelled']" :key="status" :aria-pressed="(query.follow_status || 'today') === status" :variant="(query.follow_status || 'today') === status ? 'primary' : 'secondary'" @click="navigateQuery({ follow_status: status, page: 1 })">{{ label(status) }}</UiButton>
            </nav>
        </template>
        <template v-if="data">
            <Details v-if="detail" :data="data" :capabilities="capabilities" @edit="openForm" @action="openAction" @convert="openAction('convert', $event)" @navigate="emit('navigate',$event)" @history="(key, value) => navigateQuery({ [key]: value })" />
            <UiCard v-else-if="follows">
                <EmptyState v-if="!data.data.length" title="No matching follow-ups" description="Scheduled follow-ups matching this filter will appear here." icon="calendar" />
                <UiDataTable v-else label="Lead follow-ups">
                    <thead><tr><th scope="col">Lead</th><th scope="col">Due date</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                    <tbody><tr v-for="row in data.data" :key="row.follow_id"><th scope="row"><UiButton variant="ghost" class="lead-title" @click="openLead(row)">{{ row.name }}</UiButton></th><td>{{ row.follow_date }}<template v-if="row.follow_time"> · {{ row.follow_time }}</template></td><td>{{ row.status === 'active' ? followStatus(row.follow_date, summary?.today) : label(row.status) }}</td>
                        <td><UiButton v-if="row.status === 'active' && can('follow-ups.manage')" variant="secondary" @click="openAction('complete', row, row.follow_id)">Complete</UiButton></td></tr></tbody>
                </UiDataTable>
                <ListPagination :meta="data" :loading="loading" @page="navigateQuery({ page: $event })" />
            </UiCard>
            <Board v-else-if="view === 'board'" :columns="data.columns" :today="summary?.today" :can-change="can('change-stage')" @open="openLead" @stage="lead => openAction('stage', lead)" @move="move" @more="more" />
            <UiCard v-else>
                <EmptyState v-if="!data.data.length" title="No matching leads" description="Create a lead or adjust the filters." icon="people" />
                <Table v-else :rows="data.data" :today="summary?.today" @open="openLead" />
                <ListPagination :meta="data" :loading="loading" @page="navigateQuery({ page: $event })" />
            </UiCard>
        </template>
        <UiDrawer :open="drawer" :title="editing ? 'Edit lead' : 'New lead'" :busy="saving" @close="closeForm">
            <UiRequestState :error="error" />

            <template v-if="duplicates"><p>Potential duplicate enquiries exist. Review them before continuing.</p>
                <ul><li v-for="row in duplicates.rows" :key="row.id">{{ row.name }} · {{ row.event_name || 'Event not specified' }}</li></ul>
                <UiButton :loading="saving" @click="saveForm(duplicates.input, true)">Create separate enquiry</UiButton>
                <UiButton variant="secondary" @click="duplicates = null">Review form</UiButton>
            </template>
            <LeadForm v-if="drawer" :key="editing?.id || createKey" :initial="editing" :today="localDate(agency.timezone)" :options="options" :fields="fields" :busy="saving"
                :editable-assignment="can('assign')" :can-follow="can('follow-ups.manage')" @lookup="lookups" @dirty="dirty" @submit="saveForm" />
            <template #footer><UiButton variant="secondary" :disabled="saving" @click="closeForm">Cancel</UiButton><UiButton type="submit" form="lead-form" :loading="saving">{{ editing ? 'Save lead' : 'Create lead' }}</UiButton></template>
        </UiDrawer>
        <UiDrawer :open="!!action" :title="label(action)" :busy="saving" @close="!saving && (action = null)">
            <UiRequestState :error="error" />
            <form id="lead-action-form" class="settings-form" @submit.prevent="commitAction">
                <UiSelect v-if="action === 'stage'" id="lead-next-stage" required :error="fields.stage?.[0]" label="Stage" v-model="actionStage"><option v-for="stage in stages" :key="stage" :value="stage">{{ label(stage) }}</option></UiSelect>
                <ClientPicker :duplicate-error="fields.duplicate_reviewed?.[0]" required :error="fields.client_id?.[0]" v-if="action === 'stage' && actionStage === 'won' && !actionLead.client_id && capabilities.includes('clients.view')" v-model="conversion" :api="api" :agency="agency.id" :lead="actionLead" :can-create="capabilities.includes('clients.create')" />
                <div v-if="['schedule','reschedule'].includes(action)" class="admin-grid">
                    <TextInput id="follow-date" :min="localDate(agency.timezone)" :error="fields.due_date?.[0]" label="Follow-up date" type="date" v-model="actionDate" required />
                    <TextInput v-if="Object.hasOwn(actionLead, 'follow_time')" id="follow-time" :error="fields.due_time?.[0]" label="Follow-up time" type="time" v-model="actionTime" />
                </div>
                <ClientPicker :duplicate-error="fields.duplicate_reviewed?.[0]" required :error="fields.client_id?.[0]" v-if="action === 'convert' && capabilities.includes('clients.view')" v-model="conversion" :api="api" :agency="agency.id" :lead="actionLead" :can-create="capabilities.includes('clients.create')" />
                <UiTextarea v-if="['stage','note','complete','cancel'].includes(action)" id="lead-action-message" :label="action === 'note' ? 'Note' : 'Reason / completion notes'" v-model="actionReason"
                    :required="action === 'note'" :error="fields[action === 'note' ? 'message' : action === 'stage' ? 'reason' : 'completion_note']?.[0]" :maxlength="action === 'note' ? 10000 : 2000" />
                <p v-if="['archive','restore','convert'].includes(action)">Confirm {{ action === 'convert' ? 'client conversion' : action }} for {{ actionLead?.name }}?</p>
                <p v-if="action === 'stage' && ['won','lost'].includes(actionStage)">Confirm marking this lead {{ label(actionStage) }}. Downstream records are created through their owning workflows.</p>
            </form>
            <template #footer><UiButton variant="secondary" :disabled="saving" @click="action = null">Cancel</UiButton><UiButton form="lead-action-form" type="submit" :loading="saving">Confirm {{ label(action) }}</UiButton></template>
        </UiDrawer>
    </div>
</template>
