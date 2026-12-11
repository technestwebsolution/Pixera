<script setup>
import BookingLookup from './BookingLookup.vue';
import {shootOccupiesDay} from '../bookingPresentation.js';
import {ref,computed,watch,onBeforeUnmount} from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiPageLink from '../../../components/ui/UiPageLink.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
const props=defineProps({api:Object,agency:Object,canManageCrew:Boolean,canCreate:Boolean});defineEmits(['navigate']);
const date=ref(new Intl.DateTimeFormat('en-CA',{timeZone:props.agency.timezone||'UTC',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date()));
const filtersOpen=ref(false);
const projectFilter=ref(''),crewFilter=ref(''),statusFilter=ref('');
const today=()=>new Intl.DateTimeFormat('en-CA',{timeZone:props.agency.timezone||'UTC',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
const mode=ref('month'),data=ref(null),error=ref(''),loading=ref(false);let generation=0,controller;
function range(){ const d=new Date((date.value||today())+'T12:00:00Z'),end=new Date(d); if(mode.value==='month'){d.setUTCDate(1);end.setUTCMonth(end.getUTCMonth()+1,0);}else if(mode.value==='week')end.setUTCDate(end.getUTCDate()+6);else if(mode.value==='agenda')end.setUTCDate(end.getUTCDate()+29);return {from:d.toISOString().slice(0,10),to:end.toISOString().slice(0,10)}; }
function step(direction){const d=new Date((date.value||today())+'T12:00:00Z'); if(mode.value==='month'){d.setUTCDate(1);d.setUTCMonth(d.getUTCMonth()+direction);}else d.setUTCDate(d.getUTCDate()+direction*(mode.value==='week'?7:mode.value==='agenda'?30:1));date.value=d.toISOString().slice(0,10);}
async function load(page=1){const ticket=++generation;controller?.abort();controller=new AbortController();loading.value=true;error.value='';try{const r=await props.api.projectsRequest('calendar?'+new URLSearchParams({...range(),page,...(projectFilter.value?{project_id:projectFilter.value}:{}),...(crewFilter.value?{membership_id:crewFilter.value}:{}),...(statusFilter.value?{status:statusFilter.value}:{})}),'GET',undefined,props.agency.id,controller.signal);if(ticket===generation)data.value=r.data;}catch(e){if(ticket===generation)error.value=e.message;}finally{if(ticket===generation)loading.value=false;}}
const days=computed(()=>{const r=range(),result=[];for(let d=new Date(r.from+'T12:00:00Z');d.toISOString().slice(0,10)<=r.to;d.setUTCDate(d.getUTCDate()+1))result.push(d.toISOString().slice(0,10));return result;});
function onDay(day){return (data.value?.data||[]).filter(shoot=>shootOccupiesDay(shoot,day,props.agency.timezone));}
watch([date,mode,projectFilter,crewFilter,statusFilter],()=>load(),{immediate:true});onBeforeUnmount(()=>{generation++;controller?.abort();});
</script>
<template><section class="settings-form"><div class="admin-actions"><UiButton variant="secondary" @click="date=today()">Today</UiButton><UiButton variant="secondary" @click="step(-1)">Previous</UiButton><TextInput id="calendar-date" label="Selected date" v-model="date" type="date"/><UiButton variant="secondary" @click="step(1)">Next</UiButton><UiSelect id="calendar-mode" label="Calendar view" v-model="mode"><option v-for="option in ['month','week','day','agenda']" :key="option">{{option}}</option></UiSelect></div><p>{{range().from}} — {{range().to}} · {{agency.timezone}}</p><UiRequestState :loading="loading" :error="error"/><p v-if="data&&!data.data.length">No shoots in this date range.</p><div v-if="mode!=='agenda'" class="ui-table-scroll event-calendar"><div class="event-calendar-grid"><article v-for="day in days" :key="day" class="event-calendar-day"><h3>{{new Date(day+'T12:00:00Z').toLocaleDateString(undefined,{weekday:'short',day:'numeric',month:'short',timeZone:'UTC'})}}</h3><UiPageLink v-for="shoot in onDay(day)" :key="shoot.id" :href="'/events/'+shoot.project_id+'/shoots'" @navigate="$emit('navigate',$event)">{{shoot.title}}</UiPageLink><UiButton v-if="canCreate" variant="ghost" @click="$emit('navigate','/events?new=1&date='+day)">Add Event</UiButton></article></div></div><div class="settings-list"><UiCard v-for="shoot in data?.data||[]" :key="shoot.id"><h3><UiPageLink :href="'/events/'+shoot.project_id+'/shoots'" @navigate="$emit('navigate',$event)">{{shoot.title}}</UiPageLink></h3><p>{{shoot.project_title}} · {{new Date(shoot.starts_at).toLocaleString(undefined,{timeZone:agency.timezone})}} — {{new Date(shoot.ends_at).toLocaleString(undefined,{timeZone:agency.timezone})}}</p><p>{{shoot.venue||'Venue not specified'}} · {{shoot.status}}</p></UiCard></div><ListPagination :meta="data" @page="load"/></section></template>
