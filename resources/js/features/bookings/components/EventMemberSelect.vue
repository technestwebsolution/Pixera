<script setup>
import {ref,watch,onBeforeUnmount} from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
const props=defineProps({fields:{type:Object,default:()=>({})},api:Object,agency:Object});const model=defineModel({default:''});
const search=ref(''),rows=ref(null),error=ref('');let epoch=0,controller,timer;
async function load(page=1){const ticket=++epoch;controller?.abort();controller=new AbortController();try{const r=await props.api.projectsRequest('members?'+new URLSearchParams({search:search.value,page}),'GET',undefined,props.agency.id,controller.signal);if(ticket===epoch)rows.value=r.data;}catch(e){if(ticket===epoch)error.value=e.message;}}
watch(search,()=>{clearTimeout(timer);timer=setTimeout(()=>load(),300);});load();onBeforeUnmount(()=>{epoch++;controller?.abort();clearTimeout(timer);});
</script>
<template><TextInput id="responsible-search" v-model="search" label="Search responsible members"/><UiSelect id="responsible-member" :error="fields.responsible_id?.[0]" v-model="model" label="Responsible member"><option value="">Unassigned</option><option v-if="model&&!rows?.data?.some(row=>row.id===model)" :value="model">Currently selected member</option><option v-for="member in rows?.data||[]" :key="member.id" :value="member.id">{{member.name}}</option></UiSelect><p v-if="error" role="alert">{{error}}</p><ListPagination :meta="rows" @page="load"/></template>
