<script setup>
import {computed,ref,watch,onBeforeUnmount} from 'vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiButton from '../../components/ui/UiButton.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiPageLink from '../../components/ui/UiPageLink.vue';
import UiDataTable from '../../components/ui/UiDataTable.vue';
import UiStatusBadge from '../../components/ui/UiStatusBadge.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import EmptyState from '../../components/ui/EmptyState.vue';
import ListPagination from '../../components/ui/ListPagination.vue';
import TaskCreateDrawer from './TaskCreateDrawer.vue';
import TaskDetail from './TaskDetail.vue';
const props=defineProps({api:Object,agency:Object,page:String,enabled:Boolean,capabilities:{type:Array,default:()=>[]}});const emit=defineEmits(['navigate','dirty']);
const data=ref(null),loading=ref(false),error=ref(''),search=ref(''),creating=ref(false);
const id=computed(()=>new URL(props.page||'/tasks','http://pixera.local').pathname.split('/')[2]||'');
const can=p=>props.capabilities.includes('tasks.'+p);let epoch=0,controller,timer;
async function load(page=1,documentPage=1){const ticket=++epoch;controller?.abort();data.value=null;error.value='';loading.value=false;if(!props.enabled||!props.agency?.id||!can('view'))return;controller=new AbortController();loading.value=true;
 const query=new URLSearchParams({page,...(id.value?{document_page:documentPage}:{}),...(!id.value&&search.value?{search:search.value}:{})});
 try{const result=await props.api.tasksRequest((id.value||'')+'?'+query,'GET',undefined,props.agency.id,controller.signal);if(ticket===epoch)data.value=result.data;}catch(e){if(ticket===epoch)error.value=e.message;}finally{if(ticket===epoch)loading.value=false;}}
watch(()=>[props.page,props.agency?.id,props.enabled,props.capabilities.join('|')],()=>{creating.value=false;void load();},{immediate:true});
watch(search,()=>{clearTimeout(timer);timer=setTimeout(()=>load(),300);});
onBeforeUnmount(()=>{epoch++;controller?.abort();clearTimeout(timer);});
function label(value){return {todo:'To do',in_progress:'In progress',submitted:'Submitted for review',approved:'Approved'}[value]||value;}
</script>
<template><section class="settings-form"><UiCard v-if="!enabled"><EmptyState title="Tasks unavailable" description="Tasks has not been activated for this studio."/></UiCard><template v-else>
<div class="workforce-toolbar"><p>Assigned work, deadlines and completed photographs.</p><UiButton v-if="can('manage')&&!id" @click="creating=true">New task</UiButton><UiPageLink v-if="id" href="/tasks" @navigate="emit('navigate',$event)">Back to Tasks</UiPageLink></div>
<UiCard v-if="!id"><TextInput id="tasks-search" label="Search tasks" type="search" v-model="search" maxlength="160"/></UiCard><UiRequestState :loading="loading" :error="error"/><UiButton v-if="error" variant="secondary" @click="load()">Reload task data</UiButton>
<TaskDetail v-if="id&&data&&!loading" :task="data" :api="api" :agency="agency" :capabilities="capabilities" @updated="load()" @page="load" @documents-page="load(1,$event)"/>
<UiCard v-else-if="data&&!loading"><EmptyState v-if="!data.data.length" title="No tasks yet" description="Assigned tasks will appear here with their deadlines."/><UiDataTable v-else label="Studio tasks"><thead><tr><th>Task</th><th>Assigned to</th><th>Deadline</th><th>Priority</th><th>Status</th></tr></thead><tbody><tr v-for="row in data.data" :key="row.id"><td><UiPageLink :href="'/tasks/'+row.id" @navigate="emit('navigate',$event)">{{row.title}}</UiPageLink></td><td>{{row.assignee_name}}</td><td>{{row.deadline}}</td><td>{{row.priority}}</td><td><UiStatusBadge>{{label(row.status)}}</UiStatusBadge></td></tr></tbody></UiDataTable><ListPagination :meta="data" @page="load"/></UiCard>
<TaskCreateDrawer :open="creating" :api="api" :agency="agency" :capabilities="capabilities" @close="creating=false" @dirty="emit('dirty',$event)" @created="emit('navigate','/tasks/'+$event.id)"/>
</template></section></template>
