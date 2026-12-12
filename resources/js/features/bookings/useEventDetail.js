import {ref,onBeforeUnmount} from 'vue';
import {eventRoute} from './bookingPresentation.js';
export function useEventDetail(props) {
    const route=eventRoute(props.page),data=ref(null),error=ref(''),loading=ref(false),saving=ref(false),fields=ref({});let epoch=0,controller;
    async function load(page=1){const ticket=++epoch;controller?.abort();controller=new AbortController();loading.value=true;error.value='';try{const r=await props.api.projectsRequest(route.id+'/'+route.section+'?page='+page,'GET',undefined,props.agency.id,controller.signal);if(ticket===epoch)data.value=r.data;}catch(e){if(ticket===epoch)error.value=e.message;}finally{if(ticket===epoch)loading.value=false;}}
    async function mutate(path,body,method='POST'){if(saving.value)return false;const ticket=epoch;saving.value=true;error.value='';fields.value={};try{await props.api.projectsRequest(route.id+(path?'/'+path:''),method,body,props.agency.id);if(ticket!==epoch)return false;await load();return true;}catch(e){if(ticket===epoch){error.value=e.message;fields.value=e.errors||{};}return false;}finally{saving.value=false;}}
    onBeforeUnmount(()=>{epoch++;controller?.abort();});load();
    return {route,data,error,loading,saving,fields,load,mutate};
}
