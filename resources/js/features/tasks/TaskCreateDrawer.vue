<script setup>
import {ref,watch,onBeforeUnmount} from 'vue';
import UiDrawer from '../../components/ui/UiDrawer.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import ListPagination from '../../components/ui/ListPagination.vue';
import FinancialEventPicker from '../payments/components/FinancialEventPicker.vue';
import {createRequestKey} from '../../services/requestKey.js';
const props=defineProps({open:Boolean,api:Object,agency:Object,capabilities:Array});const emit=defineEmits(['close','created','dirty']);
const form=ref({}),members=ref(null),search=ref(''),saving=ref(false),error=ref('');let epoch=0,controller,timer,initializing=false;
async function loadMembers(page=1){const ticket=++epoch;controller?.abort();controller=new AbortController();try{const response=await props.api.tasksRequest('members?'+new URLSearchParams({page,search:search.value}),'GET',undefined,props.agency.id,controller.signal);if(ticket===epoch)members.value=response.data;}catch(e){if(ticket===epoch)error.value=e.message;}}
watch(()=>props.open,open=>{epoch++;controller?.abort();clearTimeout(timer);if(!open)return;initializing=true;form.value={title:'',description:'',priority:'normal',deadline:'',assigned_membership_id:'',request_key:createRequestKey()};search.value='';error.value='';members.value=null;emit('dirty',false);void loadMembers();initializing=false;});
watch(search,()=>{if(initializing)return;clearTimeout(timer);if(props.open)timer=setTimeout(()=>loadMembers(),300);},{flush:'sync'});
async function save(){if(saving.value)return;saving.value=true;error.value='';try{const response=await props.api.tasksRequest('','POST',form.value,props.agency.id);emit('dirty',false);emit('close');emit('created',response.data);}catch(e){error.value=e.message;}finally{saving.value=false;}}
function close(){if(saving.value)return;if(form.value.title&&!window.confirm('Discard this unsaved task?'))return;emit('dirty',false);emit('close');}
onBeforeUnmount(()=>{epoch++;controller?.abort();clearTimeout(timer);});
</script>
<template><UiDrawer :open="open" title="New task" :busy="saving" @close="close"><UiRequestState :error="error"/><form id="new-task" class="settings-form" @submit.prevent="save" @input="emit('dirty',true)"><fieldset :disabled="saving"><legend>Task details</legend><TextInput id="task-title" label="Task name" v-model="form.title" maxlength="200" required/><UiTextarea id="task-description" label="Description" v-model="form.description" maxlength="10000" required/><UiSelect id="task-priority" label="Priority" v-model="form.priority"><option v-for="value in ['low','normal','high','urgent']" :key="value" :value="value">{{value}}</option></UiSelect><TextInput id="task-deadline" label="Deadline" type="date" v-model="form.deadline" required/><TextInput id="task-member-search" label="Find studio member" type="search" v-model="search"/><UiSelect id="task-assignee" label="Assigned member" v-model="form.assigned_membership_id" required><option value="">Choose a studio member</option><option v-if="form.assigned_membership_id&&!members?.data.some(row=>row.id===form.assigned_membership_id)" :value="form.assigned_membership_id">Selected studio member</option><option v-for="row in members?.data||[]" :key="row.id" :value="row.id">{{row.name}}</option></UiSelect><ListPagination :meta="members" @page="loadMembers"/><FinancialEventPicker v-if="capabilities.includes('projects.view')" v-model="form.event_id" :api="api" :agency="agency" operational/></fieldset></form><template #footer><UiButton variant="secondary" :disabled="saving" @click="close">Cancel</UiButton><UiButton form="new-task" type="submit" :loading="saving">Create task</UiButton></template></UiDrawer></template>
