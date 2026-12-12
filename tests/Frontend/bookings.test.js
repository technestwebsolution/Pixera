import assert from 'node:assert/strict';
import {after,before,test} from 'node:test';
import {createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
import {createServer} from 'vite';
import vue from '@vitejs/plugin-vue';
import {zonedTimestamp,shootPayload,eventRoute,shootOccupiesDay} from '../../resources/js/features/bookings/bookingPresentation.js';
import {createIdentityApi} from '../../resources/js/services/identityApi.js';
let server;
before(async()=>{server=await createServer({configFile:false,plugins:[vue()],appType:'custom',server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},logLevel:'error'});});
after(async()=>server?.close());
test('shoot inputs preserve overnight local times and reject DST gaps or ambiguity',()=>{
 assert.equal(zonedTimestamp('2026-12-10T22:00','Asia/Kolkata'),'2026-12-10T16:30:00.000Z');
 assert.equal(shootPayload({title:'Synthetic',timezone:'Asia/Kolkata',local_start:'2026-12-10T22:00',local_end:'2026-12-11T03:00'}).ends_at,'2026-12-10T21:30:00.000Z');
 assert.throws(()=>zonedTimestamp('2026-03-08T02:30','America/New_York'));
 assert.throws(()=>zonedTimestamp('2026-11-01T01:30','America/New_York'));
});
test('calendar uses exclusive end dates in the agency timezone',()=>{
 const shoot={starts_at:'2026-12-10T16:30:00Z',ends_at:'2026-12-10T18:30:00Z'};
 assert.equal(shootOccupiesDay(shoot,'2026-12-10','Asia/Kolkata'),true);
 assert.equal(shootOccupiesDay(shoot,'2026-12-11','Asia/Kolkata'),false);
 assert.equal(shootOccupiesDay({...shoot,ends_at:'2026-12-10T18:30:00.001Z'},'2026-12-11','Asia/Kolkata'),true);
 assert.equal(shootOccupiesDay({...shoot,ends_at:shoot.starts_at},'2026-12-10','Asia/Kolkata'),false);
});
test('disabled Events rejects direct detail loading and automatic create lookups',async()=>{
 const {default:Page}=await server.ssrLoadModule('/resources/js/features/bookings/EventsWorkspace.vue');
 for(const page of ['/projects/synthetic/crew','/projects?new=1']){
  let calls=0;
  const html=await renderToString(createSSRApp(Page,{page,enabled:false,agency:{id:'agency',timezone:'UTC'},capabilities:['projects.create'],api:{projectsRequest:async()=>{calls++;return {data:null};}}}));
  assert.equal(calls,0,page);assert.match(html,/Events activation pending/);
 }
});
test('each Event detail section requests only its scoped section',async()=>{
 const {default:Page}=await server.ssrLoadModule('/resources/js/features/bookings/EventDetails.vue');
 for(const section of ['overview','shoots','crew','deliverables','payments','documents','notes','activity']){
  const calls=[];const html=await renderToString(createSSRApp(Page,{page:'/projects/synthetic/'+section,agency:{id:'agency',timezone:'UTC'},capabilities:[],api:{projectsRequest:async(...args)=>{calls.push(args);return {data:null};}}}));
  assert.equal(calls.length,1,section);assert.equal(calls[0][0],'synthetic/'+section+'?page=1');assert.equal(calls[0][3],'agency');assert.ok(html.includes('aria-current="page"'));
 }
});
test('disabled Events makes no business requests and keeps its truthful availability state',async()=>{
 const {default:Page}=await server.ssrLoadModule('/resources/js/features/bookings/EventsWorkspace.vue');let calls=0;
 const html=await renderToString(createSSRApp(Page,{page:'/projects',enabled:false,agency:{id:'agency',timezone:'UTC'},capabilities:[],api:{projectsRequest:async()=>{calls++;return {data:null};}}}));
 assert.equal(calls,0);assert.match(html,/Events activation pending/);
});
test('calendar selection does not also fetch listing or summary datasets',async()=>{
 const {default:Page}=await server.ssrLoadModule('/resources/js/features/bookings/EventsWorkspace.vue');const calls=[];
 await renderToString(createSSRApp(Page,{page:'/projects/calendar',enabled:true,agency:{id:'agency',timezone:'UTC'},capabilities:[],api:{projectsRequest:async(path)=>{calls.push(path);return {data:null};}}}));
 assert.equal(calls.length,1);assert.ok(calls[0].startsWith('calendar?'));
});
test('Event transport binds CSRF and agency context and rejects unsafe paths',async()=>{
 const calls=[];const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=synthetic',fetchImpl:async(path,init)=>{calls.push([path,init]);return new Response(null,{status:204});}});
 await api.projectsRequest('synthetic/notes','POST',{content:'Synthetic note'},'agency');
 assert.equal(calls[1][1].headers['X-Pixera-Agency'],'agency');assert.equal(calls[1][1].headers['X-XSRF-TOKEN'],'synthetic');assert.equal(calls[1][1].credentials,'same-origin');
 assert.throws(()=>api.projectsRequest('../auth/session','GET',undefined,'agency'));
 assert.equal(eventRoute('/projects/calendar').calendar,true);
});

test('Dashboard displays real shoot totals including zero when the source is ready',async()=>{
 const {default:Summary}=await server.ssrLoadModule('/resources/js/components/dashboard/StudioSummary.vue');
 const html=await renderToString(createSSRApp(Summary,{values:{shoots:0}}));
 assert.match(html,/studio-statistic-value">0<\/p>/);
 assert.match(html,/Total Revenue/);assert.match(html,/Total Pending Amount/);
});

test('canonical Event routes preserve legacy link intent and require the existing Event capability', async () => {
 const {canonicalEventPath} = await import('../../resources/js/features/bookings/bookingPresentation.js');
 const {workspacePath} = await import('../../resources/js/features/administration/administration.js');
 for (const path of ['/events','/events/calendar','/events/synthetic/shoots?view=calendar']) {
  const legacy=path.replace('/events','/projects');
  assert.equal(canonicalEventPath(legacy),path);
  assert.equal(workspacePath(legacy,['projects.view']),path);
  assert.equal(workspacePath(path,['projects.view']),path);
  assert.notEqual(workspacePath(path,[]),path);
 }
});
