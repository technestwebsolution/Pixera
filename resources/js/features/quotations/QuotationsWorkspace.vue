<script setup>
import {defineAsyncComponent,ref} from 'vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiDrawer from '../../components/ui/UiDrawer.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import UiPageLink from '../../components/ui/UiPageLink.vue';
import EmptyState from '../../components/ui/EmptyState.vue';
import ListPagination from '../../components/ui/ListPagination.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import {useQuotationsWorkspace} from './composables/useQuotationsWorkspace.js';
import {quotationMoney} from './pricing.js';
import QuotationPreview from './components/QuotationPreview.vue';
const filterClientOpen=ref(false);
const ClientPicker=defineAsyncComponent(()=>import('../clients/components/ClientPicker.vue'));
const Editor=defineAsyncComponent(()=>import('./components/QuotationEditor.vue'));
const Directory=defineAsyncComponent(()=>import('./components/QuotationDirectory.vue'));
const Import=defineAsyncComponent(()=>import('./components/QuotationImport.vue'));
const props=defineProps({
        api:Object,
        page:String,
        agency:Object,
        enabled:{type:Boolean,default:true},
        capabilities:{type:Array,default:()=>[]}
    });
const emit=defineEmits(['navigate','dirty']);
const state=useQuotationsWorkspace(props,emit);
const {
    data,
    summary,
    definition,
    options,
    contact,
    source,
    loading,
    saving,
    error,
    fields,
    notice,
    search,
    clientId,
    leadId,
    action,
    pdfUrl,
    methodOpen,
    templateName,
    templatePrivacy,
    updateLead,
    url,
    isTemplates,
    isImport,
    isEditor,
    id,
    isList,
    totals,
    can,
    navigate,
    prefill,
    load,
    save,
    transition,
    requestAction,
    pdf,
    closePdf
}=state;
function go(path){
    emit('navigate',path);
}
function chooseClient(value){
    clientId.value=value||null;
    prefill();
}
const statuses=['all','draft','sent','accepted','declined','expired','cancelled'];
</script>
<template>
<section v-if="!enabled" class="quotations-workspace">
    <UiCard>
        <h2>
            Quotations unavailable
        </h2>
        <p>
            Local Quotations runtime activation is pending. Existing studio records are preserved.
        </p>
    </UiCard>
</section>
<section v-else class="quotations-workspace">
    <div class="workforce-toolbar">
        <p>
            Proposals, document revisions and reusable quotation templates.
        </p>
        <div class="admin-actions">
            <UiButton v-if="!isList||isTemplates" variant="secondary" @click="go('/quotations')">
                Back to Quotations
            </UiButton>
            <UiButton v-if="!isTemplates&&can('view')" variant="secondary" @click="go('/quotations/templates')">
                Templates
            </UiButton>
            <UiButton v-if="can('import')&&!isImport" variant="secondary" @click="go('/quotations/import')">
                Import
            </UiButton>
            <UiButton v-if="capabilities.includes('payments.receipts')" variant="secondary" @click="go('/payments/receipts')">Receipts</UiButton>
            <UiButton v-if="isTemplates&&isEditor&&id&&can('pdf')" variant="secondary" :loading="saving" @click="pdf()">
                Generate template PDF
            </UiButton>
            <UiButton v-if="isEditor&&(isTemplates?can('templates'):id?can('update'):can('create'))" :loading="saving" @click="save">
                {{isTemplates?'Save template':'Save quotation'}}
            </UiButton>
            <UiButton v-else-if="can('create')&&!isTemplates" @click="methodOpen=true">
                New quotation
            </UiButton>
            <UiButton v-if="isTemplates&&isList&&can('templates')" @click="go('/quotations/templates/new')">
                New template
            </UiButton>
        </div>
    </div>
    <p v-if="notice" class="success-callout" role="status">
        {{notice}}
    </p>
    <UiRequestState :loading="loading" :error="error"/>
    <UiButton v-if="error&&!isEditor" variant="secondary" @click="load">
        Retry
    </UiButton>
    <ul v-if="Object.keys(fields).length" class="field-error">
        <li v-for="(messages,key) in fields" :key="key">
            {{key}}
            :
            {{messages.join(' ')}}
        </li>
    </ul>
    <Import v-if="isImport&&can('import')" :api="api" :agency="agency.id" @navigate="go"/>
    <Editor v-else-if="isEditor&&!loading&&options" :definition="definition" :totals="totals" :options="options" :contact="contact" :source="source" :number="data?.number" :api="api" :agency="agency" :client-id="clientId" :lead-id="leadId" :capabilities="capabilities" :fields="fields" :template="isTemplates" v-model:template-name="templateName" v-model:template-privacy="templatePrivacy" @dirty="state.setDirty($event)" @client="chooseClient" @navigate="go"/>
    <template v-else-if="isList&&!isImport">
        <template v-if="!isTemplates">
            <div v-if="summary" class="client-summary">
                <UiCard v-for="row in summary.open" :key="row.currency">
                    <p>
                        {{row.count}}
                        open quotations ·
                        {{row.currency}}
                    </p>
                    <strong>
                        {{quotationMoney(row.total_minor,row.currency)}}
                    </strong>
                </UiCard>
                <UiCard v-if="!summary.open.length">
                    <p>
                        Open quotations
                    </p>
                    <strong>
                        0
                    </strong>
                    <p>
                        No open quotation value.
                    </p>
                </UiCard>
            </div>
            <UiCard>
                <div class="client-filters">
                    <TextInput id="quotations-search" label="Search number, title or authorized client contacts" v-model="search" maxlength="160"/>
                    <UiSelect id="quotations-sort" label="Sort" :model-value="url.searchParams.get('sort')||'newest'" @update:model-value="navigate({sort:$event,page:1})">
                        <option value="newest">
                            Newest
                        </option>
                        <option value="oldest">
                            Oldest
                        </option>
                        <option value="number">
                            Number
                        </option>
                    </UiSelect>
                    <UiSelect id="quotations-archive" label="Directory" :model-value="url.searchParams.get('archived')||'0'" @update:model-value="navigate({archived:$event,page:1})">
                        <option value="0">
                            Current
                        </option>
                        <option value="1">
                            Archived drafts
                        </option>
                    </UiSelect>
                    <TextInput id="quotation-date-from" label="Created from" type="date" :model-value="url.searchParams.get('date_from')||''" @update:model-value="navigate({date_from:$event,page:1})"/>
                    <TextInput id="quotation-date-to" label="Created until" type="date" :model-value="url.searchParams.get('date_to')||''" @update:model-value="navigate({date_to:$event,page:1})"/>
                </div>
                <details v-if="capabilities.includes('clients.view')" @toggle="filterClientOpen=$event.target.open">
                    <summary>
                        Filter by client
                    </summary>
                    <ClientPicker v-if="filterClientOpen" :api="api" :agency="agency.id" :can-create="false" context-message="Filter quotations by canonical client." :model-value="{client_id:url.searchParams.get('client_id')||''}" @update:model-value="navigate({client_id:$event.client_id,page:1})"/>
                </details>
                <nav class="workforce-tabs" aria-label="Quotation status">
                    <UiButton v-for="status in statuses" :key="status" :variant="(url.searchParams.get('status')||'all')===status?'primary':'secondary'" @click="navigate({status,page:1})">
                        {{status}}
                        <span v-if="summary">
                            {{status==='expired'?summary.expired_count:status==='all'?summary.counts.reduce((n,r)=>n+Number(r.count),0):Number(summary.counts.find(r=>r.status===status)?.count||0)-(status==='sent'?summary.expired_count:0)}}
                        </span>
                    </UiButton>
                </nav>
            </UiCard>
        </template>
        <UiCard v-if="data&&!loading">
            <template v-if="isTemplates">
                <EmptyState v-if="!data.data.length" title="No quotation templates" description="Save reusable native layouts or mapped PDF designs."/>
                <ul v-else class="settings-list">
                    <li v-for="row in data.data" :key="row.id">
                        <strong>
                            {{row.name}}
                        </strong>
                        ·
                        {{row.kind}}
                        · Version
                        {{row.revision}}
                        {{row.is_default?'· Default':''}}
                        <div class="admin-actions">
                            <UiButton v-if="can('templates')" variant="secondary" @click="go('/quotations/templates/'+row.id+'/edit')">
                                Edit / preview
                            </UiButton>
                            <UiButton v-if="can('create')" variant="secondary" @click="go('/quotations/new?template='+row.id)">
                                Create quotation
                            </UiButton>
                            <UiButton v-for="kind in can('templates')?['duplicate','default',row.archived_at?'restore':'archive']:[]" :key="kind" variant="secondary" @click="requestAction(kind,row)">
                                {{kind}}
                            </UiButton>
                        </div>
                    </li>
                </ul>
                <UiButton variant="secondary" @click="navigate({archived:url.searchParams.get('archived')==='1'?'0':'1',page:1})">
                    Toggle archived templates
                </UiButton>
            </template>
            <template v-else>
                <EmptyState v-if="!data.data.length" title="No matching quotations" description="Create a quotation or import an existing PDF."/>
                <Directory v-else :rows="data.data" @open="go('/quotations/'+$event.id)"/>
            </template>
            <ListPagination :meta="data" @page="navigate({page:$event})"/>
        </UiCard>
    </template>
    <template v-else-if="data&&!loading&&!isEditor">
        <UiCard>
            <h2>
                {{data.number}}
                ·
                {{data.title}}
            </h2>
            <p>
                {{data.effective_status}}
                ·
                {{quotationMoney(data.total_minor,data.currency)}}
                · Revision
                {{data.issued_version}}
            </p>
            <p>
                Valid until
                {{data.valid_until||'Not specified'}}
            </p>
            <div class="admin-actions">
                <UiButton v-if="data.status==='accepted'&&capabilities.includes('projects.convert')" variant="secondary" @click="go('/events?quotation='+id+'&revision='+data.issued_version+'&new=1')">Create / open Event</UiButton>
                <UiButton v-if="data.status==='draft'&&!data.archived_at&&can('update')" @click="go('/quotations/'+id+'/edit')">
                    Edit draft
                </UiButton>
                <UiButton v-if="can('create')" variant="secondary" @click="requestAction('duplicate')">
                    Duplicate
                </UiButton>
                <UiButton v-if="can('pdf')" :loading="saving" @click="pdf()">
                    Generate / download PDF
                </UiButton>
                <UiButton v-if="can('templates')" variant="secondary" @click="go('/quotations/templates/new?quotation='+id)">
                    Save as template
                </UiButton>
                <template v-if="can('lifecycle')">
                    <UiButton v-if="data.status==='draft'&&!data.archived_at" variant="secondary" @click="requestAction('send')">
                        Mark as Sent / issue revision
                    </UiButton>
                    <UiButton v-if="data.status!=='draft'&&!data.archived_at" variant="secondary" @click="requestAction('revise')">
                        Create revision
                    </UiButton>
                    <UiButton v-if="data.status!=='cancelled'&&!data.archived_at" variant="secondary" @click="requestAction('cancel')">
                        Cancel quotation
                    </UiButton>
                </template>
                <template v-if="data.effective_status==='sent'&&can('decide')">
                    <UiButton variant="secondary" @click="requestAction('accept')">
                        Record acceptance
                    </UiButton>
                    <UiButton variant="secondary" @click="requestAction('decline')">
                        Record decline
                    </UiButton>
                </template>
                <UiButton v-if="data.status==='draft'&&can('archive')" variant="secondary" @click="requestAction(data.archived_at?'restore':'archive')">
                    {{data.archived_at?'Restore':'Archive draft'}}
                </UiButton>
            </div>
            <p v-if="data.definition.pdf_mode==='attachment'">
                Structured metadata does not modify the immutable original attachment. Download it to review the original.
            </p>
            <UiPageLink v-if="data.client_id&&capabilities.includes('clients.view')" :href="'/clients/'+data.client_id" @navigate="go">
                View client
            </UiPageLink>
            <UiButton v-if="data.status==='accepted'&&data.lead_id&&!data.client_id&&can('lifecycle')" variant="secondary" @click="requestAction('link-client')">
                Link client after Lead conversion
            </UiButton>
            <UiPageLink v-if="data.lead_id&&capabilities.includes('leads.view')" :href="'/leads/'+data.lead_id" @navigate="go">
                View linked Lead / client conversion
            </UiPageLink>
        </UiCard>
        <QuotationPreview v-if="data.snapshot" :snapshot="data.snapshot"/>
        <UiCard>
            <h3>
                Immutable issued revisions
            </h3>
            <ul>
                <li v-for="r in data.revisions" :key="r.version">
                    Revision
                    {{r.version}}
                    ·
                    {{r.issued_at}}
                    <UiButton v-if="can('pdf')" variant="secondary" @click="pdf(r.version)">
                        Download revision
                        {{r.version}}
                    </UiButton>
                </li>
            </ul>
            <h3>
                Relevant activity
            </h3>
            <ul class="settings-list">
                <li v-for="event in data.activities" :key="event.id">
                    {{event.event}}
                    ·
                    {{event.actor_name}}
                    ·
                    {{event.created_at}}
                </li>
            </ul>
        </UiCard>
    </template>
    <UiDrawer :open="methodOpen" title="New quotation" @close="methodOpen=false">
        <div class="settings-form">
            <UiButton @click="methodOpen=false;go('/quotations/new')">
                Create blank quotation
            </UiButton>
            <UiButton variant="secondary" @click="methodOpen=false;go('/quotations/templates')">
                Create from saved template
            </UiButton>
            <p>
                Select Create quotation on an authorized Lead to retain its relationship.
            </p>
            <UiPageLink v-if="capabilities.includes('leads.view')" href="/leads" @navigate="methodOpen=false;go($event)">
                Choose an existing Lead
            </UiPageLink>
            <UiButton v-if="can('import')" variant="secondary" @click="methodOpen=false;go('/quotations/import')">
                Import existing PDF
            </UiButton>
            <UiPageLink href="/settings/google-drive" @navigate="methodOpen=false;go($event)">
                Google Drive · connection unavailable
            </UiPageLink>
        </div>
    </UiDrawer>
    <UiDrawer :open="!!action" :title="'Confirm '+action?.kind" :busy="saving" @close="!saving&&(action=null)">
        <p>
            Confirm
            {{action?.kind}}
            for
            {{action?.row?.number||action?.row?.name}}
            ?
        </p>
        <p v-if="['accept','decline'].includes(action?.kind)">
            This is a staff-recorded decision for issued revision
            {{action.row.issued_version}}
            , not a verified client signature.
        </p>
        <label v-if="action?.kind==='send'&&data?.lead_id&&capabilities.includes('leads.change-stage')">
            <input type="checkbox" v-model="updateLead"/>
            Explicitly move the linked Lead to Quoted when issuing.
        </label>
        <UiRequestState :error="error"/>
        <template #footer>
            <UiButton variant="secondary" :disabled="saving" @click="action=null">
                Cancel
            </UiButton>
            <UiButton :loading="saving" @click="transition">
                Confirm change
            </UiButton>
        </template>
    </UiDrawer>
    <UiDrawer :open="!!pdfUrl" title="Final generated PDF" @close="closePdf">
        <iframe v-if="pdfUrl" :src="pdfUrl" title="Generated quotation PDF" class="quotation-pdf-frame">
        </iframe>
        <p>
            Review every page for clipping and retained original values before sharing.
        </p>
        <template #footer>
            <a v-if="pdfUrl" :href="pdfUrl" download="quotation.pdf" class="button button-primary">
                Download PDF
            </a>
            <a v-if="pdfUrl" :href="pdfUrl" target="_blank" rel="noopener" class="button button-secondary">
                Open PDF / Print
            </a>
        </template>
    </UiDrawer>
</section>
</template>

