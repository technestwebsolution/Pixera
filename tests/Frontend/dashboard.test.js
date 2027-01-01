import test from 'node:test';
import assert from 'node:assert/strict';
import {visibleStudioNavigation,isStudioRouteActive,initials,studioNavigation} from '../../resources/js/components/layout/studioNavigation.js';
import {summaryMetrics,summaryPeriods,onboardingSteps,onboardingProgress,dashboardGreeting,quickActions,displayStatistic} from '../../resources/js/features/dashboard/dashboardPresentation.js';
import {useSidebarPreferences} from '../../resources/js/composables/useSidebarPreferences.js';
import {useAgencyLogo,safeAgencyLogoUrl} from '../../resources/js/composables/useAgencyLogo.js';
import {useIdentitySession} from '../../resources/js/composables/useIdentitySession.js';
test('sidebar uses every approved group and navigation label in order',()=>{
 assert.deepEqual(studioNavigation.map(g=>g.label),['STUDIO','SALES','WORKSPACE','AI','TEAM']);
 assert.deepEqual(studioNavigation.flatMap(g=>g.items.map(i=>i.label)),['Dashboard','Tasks','Leads','Quotations','Clients','Payments','Events','Crew','Cash Book','Galleries','AI Photo Selection','Album Studio','Same Day Posts','Invitations','Roles & Permissions','Settings']);
});
test('future links have no route and implemented links require current capabilities',()=>{
 const links=visibleStudioNavigation(['dashboard.view']).flatMap(g=>g.items);
 assert.deepEqual(links.filter(i=>i.path).map(i=>i.label),['Dashboard', 'Crew', 'Settings']);
 assert.ok(links.find(i=>i.label==='AI Photo Selection')&&!links.find(i=>i.label==='AI Photo Selection').path);
 assert.deepEqual(visibleStudioNavigation([]).flatMap(g=>g.items).filter(i=>i.path).map(i=>i.path),['/crew', '/settings']);
});
test('invitations never highlight Crew and child routes highlight the owning item',()=>{
 const links=studioNavigation.flatMap(g=>g.items);
 assert.equal(isStudioRouteActive(links.find(i=>i.label==='Crew'),'/employees/invitations'),false);
 assert.equal(isStudioRouteActive(links.find(i=>i.label==='Invitations'),'/employees/invitations'),true);
 assert.equal(isStudioRouteActive(links.find(i=>i.label==='Roles & Permissions'),'/roles/create'),true);
});
test('sidebar collapse and groups persist appearance only and tolerate unavailable storage',()=>{
 const values=new Map();const storage={getItem:k=>values.get(k),setItem:(k,v)=>values.set(k,v)};
 const preferences=useSidebarPreferences(storage);preferences.toggleCollapsed();preferences.toggleGroup('SALES');
 const restored=useSidebarPreferences(storage);assert.equal(restored.collapsed.value,true);assert.equal(restored.expanded.SALES,false);
 const saved=JSON.parse([...values.values()][0]);assert.deepEqual(Object.keys(saved),['collapsed','groups']);
 const blocked=useSidebarPreferences({getItem(){throw Error('blocked');},setItem(){throw Error('blocked');}});
 assert.doesNotThrow(()=>blocked.toggleCollapsed());assert.doesNotThrow(()=>blocked.toggleGroup('TEAM'));
});
test('malformed local preferences cannot invent groups or authority',()=>{
 const preferences=useSidebarPreferences({getItem:()=>'{broken'});
 assert.equal(preferences.collapsed.value,false);preferences.toggleGroup('platform.admin');assert.equal(preferences.expanded['platform.admin'],undefined);
});
test('greeting and current date use the actual agency timezone including date boundaries',()=>{
 const instant=new Date('2026-12-03T20:00:00Z');
 const result=dashboardGreeting('Synthetic Member','Asia/Kolkata',instant);
 assert.equal(result.date,'FRI, 4 DEC, 2026');assert.equal(result.greeting,'Good morning, Synthetic Member');
 assert.equal(dashboardGreeting('Member','America/New_York',instant).greeting,'Good afternoon, Member');
 assert.equal(dashboardGreeting('Member','invalid',instant).timezone,'UTC');
});
test('onboarding uses exactly four approved steps and only persisted studio completion',()=>{
 const steps=onboardingSteps(true);
 assert.deepEqual(steps.map(i=>i.title),['Create your studio','Add your next shoot','Photos of event','Send your client their memories']);
 assert.deepEqual(onboardingProgress(steps),{completed:1,total:4,percent:25});
 assert.ok(steps.slice(1).every(step=>step.state==='unavailable'));
 assert.equal(onboardingProgress(onboardingSteps(false)).completed,0);
});
test('summary has exactly four cards and one consistent period choice',()=>{
 assert.deepEqual(summaryMetrics.map(i=>i.title),['Total Shoots','Total Clients','Total Revenue','Total Pending Amount']);
 assert.deepEqual(summaryPeriods,['Weekly','Monthly','Yearly']);
 assert.equal(displayStatistic(null),'—');assert.equal(displayStatistic(undefined),'—');assert.equal(displayStatistic(0),'0');assert.equal(displayStatistic(1234),'1,234');
});
test('quick actions route only to implemented authorized workflows',()=>{
 const actions=quickActions(['employees.invite','roles.view']);
 assert.deepEqual(actions.filter(a=>a.available).map(a=>a.path),['/employees/invitations','/roles']);
 assert.ok(actions.filter(a=>['Add Shoot','Upload Photos','Add Client'].includes(a.label)).every(a=>!a.available));
});
test('neutral initials support long names and Unicode without inventing a role',()=>{assert.equal(initials('Synthetic Long Studio'),'SL');assert.equal(initials('  '),'—');assert.equal(initials('ગુજરાતી સ્ટુડિયો').length>0,true);});
test('private logo URLs must be same-origin and bound to the displayed agency',()=>{
 assert.equal(safeAgencyLogoUrl('https://external.test/logo.png','a','https://pixera.test'),null);
 assert.equal(safeAgencyLogoUrl('/api/v1/agency/logo?agency=b','a','https://pixera.test'),null);
 assert.equal(safeAgencyLogoUrl('/api/v1/agency/logo?agency=a','a','https://pixera.test'),'https://pixera.test/api/v1/agency/logo?agency=a');
});
test('late private logo responses cannot replace a newly selected agency logo',async()=>{
 let release;const revoked=[];const calls=[];
 const loader=useAgencyLogo({origin:'https://pixera.test',createUrl:blob=>'blob:'+blob.label,revokeUrl:url=>revoked.push(url),fetchImpl:async(url,options)=>{
  calls.push(options);
  if(url.includes('agency=a'))return new Promise(resolve=>release=resolve);
  return {ok:true,headers:{get:()=> 'image/png'},blob:async()=>({label:'b',size:1})};
 }});
 const old=loader.load('a','/api/v1/agency/logo?agency=a');
 await loader.load('b','/api/v1/agency/logo?agency=b');
 release({ok:true,headers:{get:()=> 'image/png'},blob:async()=>({label:'a',size:1})});await old;
 assert.equal(loader.src.value,'blob:b');assert.equal(calls[0].credentials,'same-origin');assert.equal(calls[0].signal.aborted,true);
 loader.dispose();assert.deepEqual(revoked,['blob:b']);assert.equal(loader.src.value,'');
});
test('unauthorized or missing logos produce initials fallback without retained bytes',async()=>{
 const loader=useAgencyLogo({origin:'https://pixera.test',fetchImpl:async()=>({ok:false,status:403})});
 await loader.load('a','/api/v1/agency/logo?agency=a');assert.equal(loader.src.value,'');assert.equal(loader.loading.value,false);loader.dispose();
});
test('complete workspace bootstrap avoids a duplicate dashboard API request',async()=>{
 let calls=0;const workspace={agency:{id:'a',name:'Actual Studio',timezone:'UTC'},roles:['Agency Admin'],capabilities:['dashboard.view'],onboarding:{studio_created:true}};
 const session=useIdentitySession({enabled:true,initialPath:'/dashboard',api:{me:async()=>({data:{user:{id:1,name:'Member'},context:{agency_id:'a'},workspace}}),dashboard:async()=>{calls++;throw Error('Duplicate request');}}});
 await session.restore();assert.equal(calls,0);assert.equal(session.dashboard.value.agency.name,'Actual Studio');assert.equal(session.page.value,'/dashboard');
});

test('Crew always targets scheduling and never highlights employee administration', () => {
 const links=visibleStudioNavigation(['employees.view']).flatMap(group=>group.items);
 const crew=links.find(link=>link.label==='Crew');
 assert.equal(crew.path,'/crew');
 assert.equal(links.find(link=>link.label==='Settings').path,'/settings');
 for(const path of ['/crew','/crew/one-day','/crew/attendance','/crew/attendance/month','/crew/attendance/leave','/crew/attendance/holidays']) assert.equal(isStudioRouteActive(crew,path),true);
 for(const path of ['/employees','/employees/create','/employees/invitations']) assert.equal(isStudioRouteActive(crew,path),false);
});

test('disabled Crew navigation preserves authenticated agency context without extra bootstrap reads',async()=>{
 let meCalls=0, featureCalls=0;
 const workspace={agency:{id:'fixture'},capabilities:['employees.view'],workforce_enabled:false,onboarding:{studio_created:true}};
 const api={
  me:async()=>{meCalls++;return {data:{user:{id:1},context:{agency_id:'fixture'},workspace}};},
  dashboard:async()=>{featureCalls++;throw Error('Unexpected dashboard request');}
 };
 const session=useIdentitySession({api,enabled:true,initialPath:'/crew'});
 await session.restore();
 assert.equal(session.page.value,'/crew');
 session.navigate('/crew/attendance');
 assert.equal(session.page.value,'/crew/attendance');
 assert.equal(meCalls,1);
 assert.equal(featureCalls,0);
 assert.equal(session.dashboard.value.agency.id,'fixture');
 session.dispose();
});

test('Events navigation uses the canonical route only with the current capability', () => {
 const enabled = visibleStudioNavigation(['projects.view']).flatMap(group => group.items).find(item => item.label === 'Events');
 assert.equal(enabled.path, '/events');
 assert.equal(isStudioRouteActive(enabled, '/events?search=wedding'), true);
 assert.equal(visibleStudioNavigation([]).flatMap(group => group.items).find(item => item.label === 'Events'), undefined);
});

test('existing Events, Clients, and Galleries actions activate only with flags and fresh capabilities', () => {
 const capabilities = ['projects.view','projects.create','clients.view','clients.create','leads.view','leads.change-stage'];
 const actions = quickActions(capabilities, {bookingsEnabled:true, clientsEnabled:true});
 assert.deepEqual(actions.filter(action => action.available).map(action => action.path), ['/events?new=1','/clients?new=1']);
 assert.equal(onboardingSteps(true, capabilities, true)[1].path, '/events?new=1');
 assert.equal(onboardingSteps(true, ['projects.view'], true)[1].state, 'unavailable');
 assert.equal(quickActions(capabilities).find(action => action.label === 'Add Shoot').available, false);

 const withGalleries = [...capabilities, 'agency.settings.update'];
 const galleryActions = quickActions(withGalleries, {bookingsEnabled:true, clientsEnabled:true});
 assert.equal(galleryActions.find(a => a.label === 'Upload Photos')?.available, true);
 assert.equal(galleryActions.find(a => a.label === 'Upload Photos')?.path, '/galleries');
 const steps = onboardingSteps(true, withGalleries, true);
 assert.equal(steps[2].state, 'available');
 assert.equal(steps[2].path, '/galleries');
 assert.equal(steps[3].state, 'available');
 assert.equal(steps[3].path, '/galleries/create');
});

test('dashboard navigation transitions directly to authorized Galleries, Roles, Invitations, and Payments without re-bootstrapping', async () => {
 let meCalls = 0;
 const workspace = {
  agency: { id: 'ag-1', name: 'Studio', timezone: 'UTC' },
  roles: ['Agency Admin'],
  capabilities: ['dashboard.view', 'agency.settings.view', 'agency.settings.update', 'employees.invite', 'roles.view', 'payments.view'],
  onboarding: { studio_created: true },
 };
 const session = useIdentitySession({
  enabled: true,
  initialPath: '/dashboard',
  api: {
   me: async () => { meCalls++; return { data: { user: { id: 1, name: 'Admin' }, context: { agency_id: 'ag-1' }, workspace } }; },
   dashboard: async () => ({}),
  },
 });
 await session.restore();
 assert.equal(meCalls, 1);
 for (const path of ['/galleries', '/galleries/create', '/employees/invitations', '/roles', '/payments/pending']) {
  session.navigate(path);
  assert.equal(session.page.value, path);
 }
 assert.equal(meCalls, 1);
 session.dispose();
});
