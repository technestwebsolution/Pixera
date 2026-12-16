import {computed,ref,watch,onBeforeUnmount,onMounted} from 'vue';
import {leadRequestKey} from '../../leads/format.js';
import { canCreateClient, clientContactQuery } from '../clientConversion.js';
export function useClientsWorkspace(props,emit){
const list=ref(null),summary=ref(null),client=ref(null),related=ref(null),loading=ref(false),saving=ref(false),error=ref(''),fields=ref({}),drawer=ref(false),editing=ref(null),dirty=ref(false),matches=ref(null),pending=ref(null),notice=ref(''),action=ref(null),search=ref('');
let generation=0,disposed=false,timer,controller,key;
const url=computed(()=>new URL(props.page,'http://workspace.test'));const id=computed(()=>url.value.pathname.split('/')[2]);const section=computed(()=>url.value.searchParams.get('section')||'overview');
const can=permission=>permission==='create'?canCreateClient(props.capabilities):props.capabilities.includes('clients.'+permission);
const api=(path='',method='GET',body,signal)=>props.api.clientsRequest(path,method,body,props.agency.id,signal);
function navigate(changes){const query=new URLSearchParams(url.value.search);query.delete('new');for(const [k,v]of Object.entries(changes)){if(v===null||v==='')query.delete(k);else query.set(k,v);}emit('navigate',url.value.pathname+(query.size?'?'+query:''));}
async function load(){const ticket=++generation;controller?.abort();controller=new AbortController();loading.value=true;error.value='';related.value=null;client.value=null;
try{if(id.value){const profile=await api(id.value,'GET',undefined,controller.signal);if(ticket!==generation)return;client.value=profile.data;
if(section.value==='events'&&props.capabilities.includes('projects.view')){const response=await props.api.projectsRequest('?'+new URLSearchParams({client_id:id.value,page:url.value.searchParams.get('page')||1}),'GET',undefined,props.agency.id,controller.signal);if(ticket!==generation)return;related.value=response.data;}
if(section.value==='payments'&&props.capabilities.includes('payments.view')){const response=await props.api.paymentsRequest('clients/'+id.value+'?page='+(url.value.searchParams.get('page')||1),'GET',undefined,props.agency.id,controller.signal);if(ticket!==generation)return;related.value=response.data;}
if(section.value==='quotations'&&props.capabilities.includes('quotations.view')){const response=await props.api.quotationsRequest('?'+new URLSearchParams({client_id:id.value,page:url.value.searchParams.get('page')||1}),'GET',undefined,props.agency.id,controller.signal);if(ticket!==generation)return;related.value=response.data;}
if(['leads','activity'].includes(section.value)){const response=await api(id.value+'/'+section.value+'?page='+(url.value.searchParams.get('page')||1),'GET',undefined,controller.signal);if(ticket!==generation)return;related.value=response.data;}
}else{const [rows,counts]=await Promise.all([api('?'+new URLSearchParams([...url.value.searchParams].filter(([key])=>['search','phone','email','status','sort','page'].includes(key))),'GET',undefined,controller.signal),api('summary','GET',undefined,controller.signal)]);if(ticket!==generation)return;list.value=rows.data;summary.value=counts.data;}
}catch(failure){if(ticket===generation&&failure.name!=='AbortError')error.value=failure.message;}finally{if(ticket===generation)loading.value=false;}}
async function openForm(row = null) {
    if (saving.value || !can(row ? 'update' : 'create')) return;
    clearTimeout(timer);
    const ticket = generation;
    fields.value = {};
    error.value = '';
    matches.value = pending.value = null;
    try {
        const profile = row ? (await api(row.id)).data : null;
        if (disposed || ticket !== generation) return;
        editing.value = profile;
        key = leadRequestKey();
        dirty.value = false;
        drawer.value = true;
    } catch (failure) {
        if (!disposed && ticket === generation) error.value = failure.message;
    }
}

function changed(value) {
    matches.value = pending.value = null;
    dirty.value = value;
    emit('dirty', value);
}

function closeForm() {
    if (saving.value || (dirty.value && !window.confirm('Discard unsaved client changes?'))) return;
    drawer.value = false;
    error.value = '';
    changed(false);
}

async function save(input, reviewed = false) {
    if (saving.value || !drawer.value || !can(editing.value ? 'update' : 'create')) return;
    if (!editing.value && (!input.lead_id || !input.expected_revision)) return;
    const ticket = generation;
    saving.value = true;
    fields.value = {};
    error.value = '';
    try {
        const query = clientContactQuery(input);
        if (!reviewed && query) {
            const duplicates = await api('duplicates?' + query);
            if (ticket !== generation || disposed) return;
            const rows = duplicates.data.filter(row => row.id !== editing.value?.id);
            if (rows.length) {
                matches.value = rows;
                pending.value = input;
                return;
            }
        }
        const version = editing.value ? { expected_revision: editing.value.revision } : { request_key: key };
        await api(editing.value?.id || '', editing.value ? 'PATCH' : 'POST', {
            ...input, ...version, duplicate_reviewed: reviewed,
        });
        if (ticket !== generation || disposed) return;
        drawer.value = false;
        changed(false);
        notice.value = editing.value ? 'Client saved.' : 'Client created. Lead marked Won.';
        await load();
    } catch (failure) {
        if (ticket === generation && !disposed) {
            error.value = failure.message;
            fields.value = failure.fields || {};
        }
    } finally {
        saving.value = false;
    }
}

async function lifecycle(){if(saving.value||!action.value)return;const ticket=generation;saving.value=true;try{const row=action.value;await api(row.id+'/'+(row.archived_at?'restore':'archive'),'POST',{expected_revision:row.revision});if(disposed||ticket!==generation)return;action.value=null;notice.value='Client lifecycle updated.';await load();}catch(failure){error.value=failure.message;}finally{saving.value=false;}}
watch(()=>props.page,async page=>{
    clearTimeout(timer);
    drawer.value=false;
    search.value=url.value.searchParams.get('search')||'';
    await load();
    if(!disposed&&props.page===page&&!id.value&&url.value.searchParams.get('new')==='1'&&can('create')&&!drawer.value)await openForm();
},{immediate:true});
watch(search,value=>{clearTimeout(timer);if(value!==(url.value.searchParams.get('search')||''))timer=setTimeout(()=>navigate({search:value,page:1}),300);});
const unload=e=>{if(dirty.value){e.preventDefault();e.returnValue='';}};onMounted(()=>window.addEventListener('beforeunload',unload));onBeforeUnmount(()=>{disposed=true;generation++;controller?.abort();clearTimeout(timer);emit('dirty',false);window.removeEventListener('beforeunload',unload);});
return{list,summary,client,related,loading,saving,error,fields,drawer,editing,matches,pending,notice,action,search,id,section,url,can,navigate,load,openForm,closeForm,changed,save,lifecycle};
}
