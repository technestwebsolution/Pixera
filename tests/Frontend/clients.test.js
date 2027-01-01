import assert from 'node:assert/strict';
import {before,after,test} from 'node:test';
import {createServer} from 'vite';import vue from '@vitejs/plugin-vue';
import {createSSRApp,createRenderer,reactive,nextTick} from 'vue';import {renderToString} from '@vue/server-renderer';
import {visibleStudioNavigation,isStudioRouteActive} from '../../resources/js/components/layout/studioNavigation.js';
import {useIdentitySession} from '../../resources/js/composables/useIdentitySession.js';
import {createIdentityApi} from '../../resources/js/services/identityApi.js';
import { canCreateClient, clientContact, clientInput } from '../../resources/js/features/clients/clientConversion.js';
let server;before(async()=>{server=await createServer({configFile:false,plugins:[vue()],appType:'custom',server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},logLevel:'error'});});after(async()=>server?.close());
const id='12345678-1234-4234-8234-123456789abc';
test('client creation requires an eligible lead and preserves its revision through contact edits', () => {
    const lead = { id, revision: 7, name: 'Synthetic', phone: '+15551234567', notes: 'Enquiry', stage: 'new' };
    const draft = clientContact(lead);
    assert.deepEqual(draft, {name: 'Synthetic', phone: '+15551234567', email: '', city: '', notes: 'Enquiry'});
    draft.name = ' Edited ';
    assert.equal(clientInput(draft, null, null), null);
    assert.equal(clientInput(draft, null, {id}), null);
    const contact = { name: 'Edited', phone: '+15551234567', email: null, city: null, notes: 'Enquiry' };
    assert.deepEqual(clientInput(draft, null, lead), { ...contact, lead_id: id, expected_revision: 7 });
    assert.deepEqual(clientInput(draft, {id}, null), contact);
});
test('lead conversion is only available with both client and lead permissions', () => {
    const permissions = ['clients.view', 'clients.create', 'leads.view', 'leads.change-stage'];
    assert.equal(canCreateClient(permissions), true);
    for (const missing of permissions) assert.equal(canCreateClient(permissions.filter(p => p !== missing)), false);
});
test('Clients sidebar and session navigation preserve their actual mounted workspace',async()=>{
 const item=visibleStudioNavigation(['clients.view']).flatMap(g=>g.items).find(x=>x.label==='Clients');assert.equal(item.path,'/clients');assert.equal(isStudioRouteActive(item,'/clients/'+id),true);assert.equal(isStudioRouteActive(item,'/leads'),false);
 let calls=0;const s=useIdentitySession({enabled:true,initialPath:'/clients',api:{me:async()=>{calls++;return {data:{user:{id:1},context:{agency_id:'fixture'},workspace:{agency:{id:'fixture'},capabilities:['clients.view'],onboarding:{}}}};}}});await s.restore();s.navigate('/clients/'+id+'?section=activity');assert.equal(s.page.value,'/clients/'+id+'?section=activity');assert.equal(calls,1);
});
test('Clients composition requests only directory data or the selected profile section',async()=>{
 const {default:Page}=await server.ssrLoadModule('/resources/js/features/clients/ClientsWorkspace.vue');
 for(const [page,expected]of [['/clients',['','summary']],['/clients/'+id,[id]],['/clients/'+id+'?section=activity',[id]],['/clients/'+id+'?section=leads',[id]],['/clients/'+id+'?section=payments',[id]]]){
 const calls=[];await renderToString(createSSRApp(Page,{page,agency:{id:'fixture'},capabilities:['clients.view'],api:{clientsRequest:async path=>{calls.push(path.split('?')[0]);return {data:{id,name:'Synthetic',data:[],total:0}};}}}));await new Promise(r=>setTimeout(r,0));assert.deepEqual(calls,expected,page);
 }
});
test('shared ClientForm renders validation, supported inputs and existing values',async()=>{
 const {default:Form}=await server.ssrLoadModule('/resources/js/features/clients/components/ClientForm.vue');const html=await renderToString(createSSRApp(Form,{initial:{name:'Synthetic',city:'City'},fields:{name:['Name required']}}));assert.match(html,/value="Synthetic"/);assert.match(html,/Name required/);for(const field of ['name','phone','city','email','notes'])assert.match(html,new RegExp('id="client-'+field+'"'));assert.match(html,/maxlength="5000"/);
});
test('directory actions reflect permissions and archived lifecycle',async()=>{
 const {default:Directory}=await server.ssrLoadModule('/resources/js/features/clients/components/ClientDirectory.vue');const rows=[{id,name:'Synthetic',archived_at:'2026-01-01',created_at:'2026-01-01'}];const html=await renderToString(createSSRApp(Directory,{rows,capabilities:['clients.view','clients.restore']}));assert.match(html,/Restore/);assert.match(html,/Archived/);assert.doesNotMatch(html,/>Edit</);assert.match(html,/role="region"/);
});
test('profile sections preserve explicit unavailable integrations',async()=>{
 const {default:Profile}=await server.ssrLoadModule('/resources/js/features/clients/components/ClientProfile.vue');const html=await renderToString(createSSRApp(Profile,{client:{id,name:'Synthetic'},section:'payments',capabilities:['clients.view']}));assert.match(html,/payments unavailable/);assert.doesNotMatch(html,/Received revenue/);assert.match(html,/Back|Overview/);
 const tabs=html.match(/<nav[^>]*aria-label="Client profile sections".*?<\/nav>/s)[0];
 assert.match(tabs,/Overview.*Payments.*Galleries/s);
 assert.doesNotMatch(tabs,/Leads|Quotations|Events|Activity/);
});
function mount(props){let state;const previous=globalThis.window;globalThis.window={addEventListener(){},removeEventListener(){},confirm:()=>false};const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),insert(){},remove(){},setText(){},setElementText(){},parentNode:()=>null,nextSibling:()=>null,patchProp(){}});return import('../../resources/js/features/clients/composables/useClientsWorkspace.js').then(({useClientsWorkspace})=>{const events=[];const app=renderer.createApp({setup(){state=useClientsWorkspace(props,(...args)=>events.push(args));return()=>null;}});app.mount({});return{state,events,dispose(){app.unmount();globalThis.window=previous;}};});}
const settle=()=>new Promise(r=>setTimeout(r,0));
test('mounted Clients state preserves failed form, duplicate review and successful updates',async()=>{
 let fail=true;const writes=[];const props=reactive({page:'/clients',agency:{id:'fixture'},capabilities:['clients.view','clients.create','leads.view','leads.change-stage'],api:{clientsRequest:async(path,method,body)=>{
 if(method==='POST'){writes.push(body);if(fail)throw Object.assign(new Error('Invalid'),{fields:{name:['Invalid name']}});return {data:{id}};}
 if(path.startsWith('duplicates'))return {data:[{id,name:'Matching'}]};return{data:path==='summary'?{total:1,active:1,archived:0}:{data:[],total:0}};
 }}});const {state:s,events,dispose}=await mount(props);try{await settle();await s.openForm();assert.equal(s.drawer.value,true);s.changed(true);s.closeForm();assert.equal(s.drawer.value,true);await s.save({name:'New',phone:'+15551234567',lead_id:id,expected_revision:2});assert.equal(s.matches.value.length,1);assert.equal(writes.length,0);await s.save({name:'New',phone:'+15551234567',lead_id:id,expected_revision:2},true);assert.equal(s.drawer.value,true);assert.equal(s.fields.value.name[0],'Invalid name');fail=false;await s.save({name:'New',phone:'+15551234567',lead_id:id,expected_revision:2},true);assert.equal(s.drawer.value,false);assert.equal(writes[0].request_key,writes[1].request_key);assert.equal(writes[1].lead_id,id);assert.equal(writes[1].expected_revision,2);assert.equal(events.at(-1)[0],'dirty');}finally{dispose();}
});
test('stale client profile responses never replace the selected profile',async()=>{
 let release;const props=reactive({page:'/clients/'+id,agency:{id:'fixture'},capabilities:['clients.view'],api:{clientsRequest:async path=>path===id?new Promise(r=>release=r):{data:{id:'other',name:'Selected'}}}});const{state:s,dispose}=await mount(props);try{props.page='/clients/aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';await nextTick();await settle();release({data:{id,name:'Stale'}});await settle();assert.equal(s.client.value.name,'Selected');}finally{dispose();}
});
test('archive confirms through persisted revision and refreshes affected directory',async()=>{
 const calls=[];const props=reactive({page:'/clients',agency:{id:'fixture'},capabilities:['clients.view','clients.archive'],api:{clientsRequest:async(path,method,body)=>{calls.push([path,method,body]);return{data:{data:[],total:0}};}}});const{state:s,dispose}=await mount(props);try{await settle();s.action.value={id,revision:7};await s.lifecycle();const write=calls.find(c=>c[1]==='POST');assert.equal(write[0],id+'/archive');assert.equal(write[2].expected_revision,7);assert.equal(s.action.value,null);}finally{dispose();}
});
test('Clients transport preserves agency binding and CSRF',async()=>{
 const calls=[];const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=fixture',fetchImpl:async(path,options)=>{calls.push([path,options]);return{ok:true,status:200,json:async()=>({data:{}})};}});await api.clientsRequest('','POST',{name:'Synthetic'},'agency');assert.equal(calls[1][0],'/api/v1/clients');assert.equal(calls[1][1].headers['X-Pixera-Agency'],'agency');assert.equal(calls[1][1].credentials,'same-origin');assert.equal(calls[1][1].headers['X-XSRF-TOKEN'],'fixture');
});


test('Dashboard Add Client opens its authorized form without forwarding UI query parameters to the API', async () => {
 const calls=[];
 const props=reactive({page:'/clients?new=1&search=Synthetic&status=active',agency:{id:'fixture'},capabilities:['clients.view','clients.create','leads.view','leads.change-stage'],api:{clientsRequest:async(path,method)=>{calls.push([path,method]);return {data:{data:[],total:0}};}}});
 const {state,events,dispose}=await mount(props);
 try {
  await settle();
  assert.equal(state.drawer.value,true);
  assert.deepEqual(calls.map(call=>call[0]),['?search=Synthetic&status=active','summary']);
  assert.ok(calls.every(call=>call[1]==='GET'));
  state.navigate({sort:'name'});
  assert.equal(events.at(-1)[1],'/clients?search=Synthetic&status=active&sort=name');
 } finally {dispose();}
});

test('Add Client query cannot open a creation form without current create permission', async () => {
 const props=reactive({page:'/clients?new=1',agency:{id:'fixture'},capabilities:['clients.view'],api:{clientsRequest:async()=>({data:{data:[],total:0}})}});
 const {state,dispose}=await mount(props);
 try {await settle();assert.equal(state.drawer.value,false);await state.openForm();assert.equal(state.drawer.value,false);}finally{dispose();}
});
