import { computed, ref, watch, onBeforeUnmount } from 'vue';
import { paymentSection } from './paymentsPresentation.js';
export function usePaymentsWorkspace(props,emit) {
    const data=ref(null), loading=ref(false), error=ref(''), drawer=ref(false), selectedEvent=ref(''), selectedClient=ref('');
    const search=ref(''),client=ref(''),event=ref(''),from=ref(''),to=ref(''),cutoff=ref(''),status=ref(''),method=ref('');
    const section=computed(()=>paymentSection(props.page));
    let synchronizing=false,ticket=0, controller, timer;
    const can=permission=>props.enabled&&props.capabilities.includes('payments.'+permission);
    async function load(page=1) {
        const id=++ticket;controller?.abort();data.value=null;error.value='';
        if(!props.enabled||!props.agency?.id||!can('view')){loading.value=false;return;}
        if(section.value==='receipts'&&!can('receipts')){loading.value=false;error.value='Receipt access requires permission.';return;}
        loading.value=true;controller=new AbortController();
        const query=new URLSearchParams({section:section.value,page});
        for(const [key,value] of Object.entries({search:search.value,client_id:client.value,event_id:event.value,from:from.value,to:to.value,cutoff:cutoff.value,status:status.value,method:method.value}))if(value)query.set(key,value);
        try {const response=await props.api.paymentsRequest('?'+query,'GET',undefined,props.agency.id,controller.signal);if(id===ticket)data.value=response.data;}
        catch(failure){if(id===ticket)error.value=failure.message;}
        finally{if(id===ticket)loading.value=false;}
    }
    function open(row=null){selectedEvent.value=row?.event_id||'';selectedClient.value=row?.client_id||'';drawer.value=true;}
    function navigate(next){emit('navigate','/payments/'+next);}
    watch(()=>[props.page,props.agency?.id,props.enabled],()=>{
        synchronizing=true;
        const query=new URL(props.page,'http://pixera.local').searchParams;
        client.value=query.get('client_id')||'';event.value=query.get('event_id')||'';synchronizing=false;void load();
        if(query.get('new')==='1'&&can('record'))open();
    },{immediate:true});
    watch([client,event,from,to,cutoff,status,method],()=>{if(synchronizing)return;clearTimeout(timer);timer=setTimeout(()=>load(),150);},{flush:'sync'});
    watch(search,()=>{if(synchronizing)return;clearTimeout(timer);timer=setTimeout(()=>load(),300);},{flush:'sync'});
    onBeforeUnmount(()=>{ticket++;controller?.abort();clearTimeout(timer);});
    return {data,loading,error,drawer,selectedEvent,selectedClient,search,client,event,from,to,cutoff,status,method,section,can,load,open,navigate};
}
