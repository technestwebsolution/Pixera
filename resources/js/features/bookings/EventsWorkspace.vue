<script setup>
import { defineAsyncComponent, ref, watch, onBeforeUnmount } from 'vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiDrawer from '../../components/ui/UiDrawer.vue';
import UiDataTable from '../../components/ui/UiDataTable.vue';
import UiStatusBadge from '../../components/ui/UiStatusBadge.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import EmptyState from '../../components/ui/EmptyState.vue';
import TextInput from '../../components/ui/TextInput.vue';
import ListPagination from '../../components/ui/ListPagination.vue';
import ClientPicker from '../clients/components/ClientPicker.vue';
import { leadRequestKey } from '../leads/format.js';
import { blankQuotation } from '../quotations/pricing.js';
import { shootPayload, eventRoute } from './bookingPresentation.js';
const EventDetails = defineAsyncComponent(() => import('./EventDetails.vue'));
const EventCalendar = defineAsyncComponent(() => import('./components/EventCalendar.vue'));
import BookingLookup from './components/BookingLookup.vue';
import EventClientCreation from './components/EventClientCreation.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import {quotationMoney} from '../quotations/pricing.js';
import UiPageLink from '../../components/ui/UiPageLink.vue';
import EventForm from './components/EventForm.vue';
const props = defineProps({ api: Object, agency: Object, capabilities: { type: Array, default: () => [] }, enabled: Boolean, page: {type:String,default:'/events'} });
const emit = defineEmits(['dirty','navigate']);
const initial=eventRoute(props.page);
const view = ref(initial.calendar?'calendar':initial.url.searchParams.get('view')||'list');
const status=ref('all'),sort=ref('newest'),from=ref(''),to=ref(''),clientFilter=ref(initial.url.searchParams.get('client_id')||''),options=ref(null),newClient=ref(false),conversion=ref(null),conversionError=ref('');
const eventType = ref('');
const search = ref(''), rows = ref(null), loading = ref(false), error = ref(''), fields = ref({});
const savedEvent=ref(null),clientFilterOpen=ref(false);
const drawer = ref(false), saving = ref(false), dirty = ref(false), draft = ref({}), client = ref({});
let timer, generation = 0, controller, disposed=false;
const canCreate = () => props.enabled && props.capabilities.includes('projects.create');
async function load(page = 1) {
    if (!props.enabled || eventRoute(props.page).id || view.value==='calendar') return;
    const ticket = ++generation;
    controller?.abort(); controller = new AbortController(); loading.value = true; error.value = '';
    try {
        const response = await props.api.projectsRequest('?' + new URLSearchParams({ search: search.value,...(eventType.value?{event_type:eventType.value}:{}),status:status.value,sort:sort.value,page,...(from.value?{from:from.value}:{}),...(to.value?{to:to.value}:{}),...(clientFilter.value?{client_id:clientFilter.value}:{}),...(eventRoute(props.page).url.searchParams.has('lead_id')?{lead_id:eventRoute(props.page).url.searchParams.get('lead_id')}:{}) }), 'GET', undefined, props.agency.id, controller.signal);
        if (ticket === generation) rows.value = response.data;
    } catch (failure) { if (ticket === generation) error.value = failure.message; }
    finally { if (ticket === generation) loading.value = false; }
}
async function open() {
    if (!canCreate()) return;
    savedEvent.value=null;conversionError.value='';
    draft.value = { title: '', event_type:'', location: '', description: '', internal_notes:'',lead_id:'',shoots:[],deliverables:[],include_pricing:false,pricing:blankQuotation(props.agency.currency||'INR'),request_key: leadRequestKey() };
    try{const response=await props.api.projectsRequest('options','GET',undefined,props.agency.id);if(disposed)return;options.value=response.data;}catch(e){error.value=e.message;}
    const query=eventRoute(props.page).url.searchParams;
    client.value = query.get('client')?{client_id:query.get('client')}:{};draft.value.lead_id=query.get('lead')||''; fields.value = {}; drawer.value = true;conversion.value=null;
    if(query.get('quotation')) {try{const r=await props.api.projectsRequest('quotations/'+query.get('quotation')+'/conversion?revision='+query.get('revision'),'GET',undefined,props.agency.id);if(disposed)return;conversion.value=r.data;if(r.data.snapshot.client_id)client.value={client_id:r.data.snapshot.client_id};if(r.data.project_id){drawer.value=false;emit('navigate','/events/'+r.data.project_id);}else draft.value.title=r.data.snapshot.services?.[0]?.title||'Event from '+r.data.snapshot.number;}catch(e){conversionError.value=e.message;}}
}
function changed() { dirty.value = true; emit('dirty', true); }
function close() {
    if (saving.value || (dirty.value && !window.confirm('Discard unsaved event changes?'))) return;
    drawer.value = false; dirty.value = false; emit('dirty', false);
}
async function save(confirm=false) {
    if (saving.value || savedEvent.value) return;
    saving.value = true; error.value = ''; fields.value = {};
    try {
        const created = conversion.value ? await props.api.projectsRequest('quotations/'+conversion.value.snapshot.quotation_id+'/conversion','POST',{revision:conversion.value.snapshot.version,title:draft.value.title,event_type:draft.value.event_type||null,location:draft.value.location,client_id:client.value.client_id||null,internal_notes:draft.value.internal_notes,shoots:draft.value.shoots.map(shootPayload),deliverables:draft.value.deliverables,request_key:draft.value.request_key},props.agency.id) : await props.api.projectsRequest('', 'POST', { title:draft.value.title,event_type:draft.value.event_type||null,location:draft.value.location,description:draft.value.description,internal_notes:draft.value.internal_notes,lead_id:draft.value.lead_id||null,shoots:draft.value.shoots.map(shootPayload),deliverables:draft.value.deliverables,request_key:draft.value.request_key,...(draft.value.include_pricing?{pricing:{...draft.value.pricing,title:draft.value.title}}:{}),client_id: client.value.client_id || null }, props.agency.id);
        if(disposed)return;
        savedEvent.value=created.data.id;
        if(confirm)await props.api.projectsRequest(created.data.id+'/lifecycle','POST',{status:'confirmed',expected_revision:1},props.agency.id);
        dirty.value = false; emit('dirty', false); drawer.value = false; await load();
    } catch (failure) { error.value = failure.message; fields.value = failure.errors || {}; }
    finally { saving.value = false; }
}
watch([view,status,sort,from,to,clientFilter,eventType],()=>{controller?.abort();generation++;rows.value=null;if(!eventRoute(props.page).id)load();});
watch(search, () => { clearTimeout(timer); timer = setTimeout(() => load(), 300); });
watch(() => props.agency?.id, () => { rows.value = null; drawer.value = false; load(); }, { immediate: true });
watch(() => props.page, (page, previous) => {
    const route = eventRoute(page);
    const nextView = route.calendar ? 'calendar' : route.url.searchParams.get('view') || 'list';
    const viewChanged = view.value !== nextView;
    view.value = nextView;
    if (route.id) {
        controller?.abort();
        generation++;
        rows.value = null;
    } else if (!viewChanged && previous && eventRoute(previous).id) {
        void load();
    }
    if (route.url.searchParams.get('new') === '1' && !drawer.value && canCreate()) void open();
}, { immediate: true });
onBeforeUnmount(() => { disposed=true;generation++; controller?.abort(); clearTimeout(timer); });
</script>

<template>
    <EventDetails v-if="enabled && eventRoute(page).id" :key="page" :api="api" :agency="agency" :page="page" :capabilities="capabilities" @navigate="emit('navigate',$event)" @dirty="emit('dirty',$event)"/><section v-else class="events-workspace">
        <p class="muted">Search, filter and manage your studio’s events and bookings.</p>
        <UiCard v-if="!enabled"><EmptyState title="Events activation pending" description="Event scheduling is not yet activated for this runtime. Existing studio records are preserved." /></UiCard>
        <template v-else>
            <nav class="workforce-tabs" aria-label="Event views"><UiButton v-for="mode in ['list','board','calendar']" :key="mode" :variant="view===mode?'primary':'secondary'" @click="view=mode">{{mode}}</UiButton></nav>
            <EventCalendar :can-create="canCreate()" :can-manage-crew="capabilities.includes('projects.crew.manage')" v-if="view==='calendar'" :api="api" :agency="agency" @navigate="emit('navigate',$event)"/>
            <div v-if="rows?.summary" class="client-summary"><UiCard v-for="[key,label] in [['total','Total Events'],['upcoming_shoots','Upcoming shoots'],['in_progress','In-progress Events'],['completed','Completed Events']]" :key="key"><p>{{label}}</p><strong>{{rows.summary[key]}}</strong></UiCard></div><div v-if="view!=='calendar'" class="admin-grid"><UiSelect id="events-filter-status" v-model="status" label="Status"><option v-for="state in ['all','draft','confirmed','in_progress','post_production','completed','cancelled']" :key="state">{{state}}</option></UiSelect><UiSelect id="events-sort" v-model="sort" label="Sort"><option value="newest">Newest</option><option value="name">Event title</option></UiSelect><TextInput id="events-type-filter" v-model="eventType" label="Event type" maxlength="150"/><TextInput id="events-from" v-model="from" label="Shoot dates from" type="date"/><TextInput id="events-to" v-model="to" label="Shoot dates through" type="date"/><details v-if="capabilities.includes('clients.view')" @toggle="clientFilterOpen=$event.target.open"><summary>Filter client</summary><BookingLookup v-if="clientFilterOpen" v-model="clientFilter" kind="client" label="Client" :api="api" :agency="agency"/></details></div><div class="events-toolbar">
                <TextInput id="events-search" v-model="search" label="Search events" type="search" placeholder="Search by event title or number" maxlength="160" />
                <UiButton v-if="canCreate()" @click="open">Create event</UiButton>
            </div>
            <UiRequestState :loading="loading" :error="error" />
            <UiCard v-if="rows && !loading && !rows.data.length">
                <EmptyState title="Your events start here" description="Create an event draft, connect your client, and prepare its shoots, crew and deliverables." />
                <div class="events-empty-action"><UiButton v-if="canCreate()" @click="open">Create your first event</UiButton></div>
            </UiCard>
            <div v-else-if="rows && !loading && view==='board'" class="leads-board"><section v-for="status in ['draft','confirmed','in_progress','post_production','completed']" :key="status" class="lead-column"><h2>{{status.replaceAll('_',' ')}}</h2><UiCard v-for="row in rows.data.filter(r=>r.status===status)" :key="row.id"><UiPageLink :href="'/events/'+row.id" @navigate="emit('navigate',$event)">{{row.title}}</UiPageLink><p>{{row.number}}</p></UiCard></section><ListPagination :meta="rows" @page="load"/></div>
            <UiCard v-else-if="rows && !loading && view==='list'">
                <UiDataTable label="Studio events">
                    <thead><tr><th scope="col">Event</th><th scope="col">Number</th><th scope="col">Status</th><th scope="col">Client</th><th scope="col">Event dates</th><th scope="col">Next shoot</th><th scope="col">Crew assignments</th><th scope="col">Deliverables</th><th scope="col">Package value</th><th scope="col">Venue</th></tr></thead>
                    <tbody><tr v-for="row in rows.data" :key="row.id"><th scope="row"><UiPageLink :href="'/events/'+row.id" @navigate="emit('navigate',$event)">{{ row.title }}</UiPageLink></th><td>{{ row.number }}</td><td><UiStatusBadge>{{ row.status }}</UiStatusBadge></td><td>{{row.client_name||'Not selected'}}</td><td>{{row.first_shoot||'Not scheduled'}}<template v-if="row.last_shoot"> — {{row.last_shoot}}</template></td><td>{{row.next_shoot||'Not scheduled'}}</td><td>{{row.assigned_crew}}</td><td>{{row.completed_deliverables}} / {{row.active_deliverables}}</td><td>{{row.total_minor!=null?quotationMoney(row.total_minor,row.currency):'Unavailable'}}</td><td>{{ row.location || 'Not specified' }}</td></tr></tbody>
                </UiDataTable>
                <ListPagination :meta="rows" :loading="loading" @page="load" />
            </UiCard>
        </template>
        <UiDrawer class="event-create-drawer" :open="drawer" title="New event" :busy="saving" @close="close">
            <UiRequestState :error="error||conversionError" /><ul v-if="Object.keys(fields).length" role="alert"><li v-for="(messages,field) in fields" :key="field">{{field}}: {{messages.join(', ')}}</li></ul><UiCard v-if="conversion"><h3>Accepted quotation review</h3><p>{{conversion.snapshot.number}} · Revision {{conversion.snapshot.version}}</p><p>{{conversion.review_required}}</p><p v-for="(service,index) in conversion.snapshot.services" :key="index">{{service.title}} · {{service.date||'Date needs review'}} · {{service.description}}</p></UiCard>
            <EventForm :can-create-client="capabilities.includes('clients.create')" :conversion="!!conversion" v-if="drawer" v-model="draft" :fields="fields" :busy="saving" :roles="options?.crew_roles||[]" :timezone="agency.timezone" @dirty="changed" @submit="save()" @new-client="capabilities.includes('clients.create')&&(newClient=true)">
                <template #client><ClientPicker v-if="capabilities.includes('clients.view')" v-model="client" :api="api" :agency="agency.id" :can-create="false" context-message="Choose a client for this event, or leave it unassigned while preparing the draft." /><p v-else class="muted">Client selection requires Clients view permission. You can save an unassigned draft.</p></template>
            </EventForm>
            <template #footer><UiButton v-if="savedEvent" variant="secondary" @click="drawer=false;dirty=false;emit('dirty',false);emit('navigate','/events/'+savedEvent)">Open saved Event</UiButton><UiButton variant="secondary" :disabled="saving" @click="close">Cancel</UiButton><UiButton form="event-form" type="submit" :loading="saving" :disabled="!!savedEvent">Save draft</UiButton><UiButton :disabled="saving||!!savedEvent" @click="save(true)">Save and confirm</UiButton></template>
        </UiDrawer>
        <EventClientCreation :open="newClient" :api="api" :agency="agency" @close="newClient=false" @created="client={client_id:$event.id};newClient=false"/>
    </section>
</template>
