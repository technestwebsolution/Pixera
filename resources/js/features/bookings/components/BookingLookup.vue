<script setup>
import {ref,watch,onBeforeUnmount,useId} from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
const props=defineProps({api:Object,agency:Object,kind:String,label:String});
const model=defineModel({default:''});const id=useId();
const search=ref(''),rows=ref(null),error=ref('');let epoch=0,controller,timer;
async function load(page=1){const ticket=++epoch;controller?.abort();controller=new AbortController();const query='?'+new URLSearchParams({search:search.value,page});try{const r=props.kind==='client'?await props.api.clientsRequest(query,'GET',undefined,props.agency.id,controller.signal):await props.api.projectsRequest((props.kind==='member'?'members':'')+query,'GET',undefined,props.agency.id,controller.signal);if(ticket===epoch)rows.value=r.data;}catch(e){if(ticket===epoch)error.value=e.message;}}
watch(search,()=>{clearTimeout(timer);timer=setTimeout(()=>load(),300);});load();onBeforeUnmount(()=>{epoch++;controller?.abort();clearTimeout(timer);});
</script>
<template><div class="settings-form"><TextInput :id="id+'-search'" v-model="search" :label="'Search '+label.toLowerCase()"/><UiSelect :id="id+'-select'" v-model="model" :label="label"><option value="">All / unassigned</option><option v-if="model&&!rows?.data?.some(row=>row.id===model)" :value="model">Current selection</option><option v-for="row in rows?.data||[]" :key="row.id" :value="row.id">{{row.name||row.title}}</option></UiSelect><p v-if="error" role="alert">{{error}}</p><ListPagination :meta="rows" @page="load"/></div></template>
