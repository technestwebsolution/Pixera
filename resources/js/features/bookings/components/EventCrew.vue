<script setup>
import {ref,watch,onBeforeUnmount} from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
const props=defineProps({data:Object,mutate:Function,saving:Boolean,canManage:Boolean,api:Object,agency:Object});
const search=ref(''),members=ref(null),selected=ref({}),error=ref('');let controller,timer,epoch=0;
async function load(page=1){if(!props.canManage)return;const ticket=++epoch;controller?.abort();controller=new AbortController();try{const r=await props.api.projectsRequest('members?'+new URLSearchParams({search:search.value,page}),'GET',undefined,props.agency.id,controller.signal);if(ticket===epoch)members.value=r.data;}catch(e){if(ticket===epoch)error.value=e.message;}}
watch(search,()=>{clearTimeout(timer);timer=setTimeout(()=>load(),300);});load();onBeforeUnmount(()=>{epoch++;clearTimeout(timer);controller?.abort();});
const assigned=shoot=>props.data.assignments.filter(a=>a.event_id===shoot.id);
const requirements=shoot=>props.data.requirements.filter(r=>r.event_id===shoot.id);
function remaining(shoot,r){return Math.max(0,r.quantity-assigned(shoot).filter(a=>a.role===r.role).length);}
</script>
<template><div class="settings-form"><template v-if="canManage"><TextInput id="crew-search" v-model="search" label="Search active studio members"/><p v-if="error" role="alert">{{error}}</p><ListPagination :meta="members" @page="load"/></template><UiCard v-for="shoot in data?.shoots||[]" :key="shoot.id"><h2>{{shoot.title}}</h2><p>{{shoot.starts_at}} — {{shoot.ends_at}} · {{shoot.status}}</p><div v-for="requirement in requirements(shoot)" :key="requirement.id" class="settings-form"><p>{{requirement.role}}: {{requirement.quantity}} required · {{remaining(shoot,requirement)}} open</p><template v-if="canManage&&remaining(shoot,requirement)"><UiSelect :id="'assign-'+requirement.id" v-model="selected[requirement.id]" label="Active member"><option value="">Choose member</option><option v-for="member in members?.data||[]" :key="member.id" :value="member.id">{{member.name}}</option></UiSelect><UiButton :disabled="!selected[requirement.id]||saving" @click="mutate('shoots/'+shoot.id+'/assign',{membership_id:selected[requirement.id],role:requirement.role,expected_revision:shoot.revision})">Check availability and assign</UiButton></template></div><ul><li v-for="assignment in assigned(shoot)" :key="assignment.id">{{assignment.name||'Assigned studio member'}} · {{assignment.role}} <UiButton v-if="canManage" variant="secondary" :disabled="saving" @click="mutate('assignments/'+assignment.id+'/remove',{expected_revision:shoot.revision})">Remove / replace</UiButton></li></ul><p v-if="!requirements(shoot).length">No crew requirements configured for this shoot.</p></UiCard><p class="muted">Overlapping confirmed assignments and approved leave block assignment. Holidays and working hours are context, not automatic prohibitions.</p></div></template>
