import test, {before,after} from 'node:test';
import assert from 'node:assert/strict';
import {createServer} from 'vite';
import vue from '@vitejs/plugin-vue';
import {createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
import {studioNavigation} from '../../resources/js/components/layout/studioNavigation.js';
let server;
before(async()=>{server=await createServer({configFile:false,plugins:[vue()],server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},appType:'custom',logLevel:'error'});});
after(async()=>{await server?.close();});
async function render(path,props={}){const module=await server.ssrLoadModule('/resources/js/'+path);return renderToString(createSSRApp(module.default,props));}
test('actual statistic component never substitutes zero for unavailable facts',async()=>{
 const unavailable=await render('components/dashboard/StatisticCard.vue',{title:'Total Revenue',period:'Monthly',value:0,state:'unavailable'});
 assert.match(unavailable,/Total Revenue/);assert.match(unavailable,/Monthly/);assert.match(unavailable,/>—<\/p>/);assert.match(unavailable,/Coming Soon/);
 const ready=await render('components/dashboard/StatisticCard.vue',{title:'Total Shoots',period:'Weekly',value:0,state:'ready'});
 assert.match(ready,/>0<\/p>/);
 const error=await render('components/dashboard/StatisticCard.vue',{title:'Total Shoots',period:'Yearly',state:'error'});assert.match(error,/role="alert"/);
});
test('actual dashboard composition shows the approved four unknown summaries and real setup state',async()=>{
 const html=await render('features/dashboard/pages/DashboardPage.vue',{preview:false,userName:'Synthetic Actual Member',timezone:'Asia/Kolkata',onboarding:{studio_created:true},capabilities:['employees.invite','roles.view','agency.settings.view']});
 for(const label of ['Total Shoots','Total Clients','Total Revenue','Total Pending Amount',"Today's Shoots",'Quick Actions','Add a Shoot','Upload Photos','Send your client their memories'])assert.ok(html.includes(label)||html.includes(label.replace("'","&#39;")));
 assert.match(html,/Synthetic Actual Member/);assert.match(html,/1 of 4 steps completed/);
 assert.equal((html.match(/class="studio-statistic-value">—<\/p>/g)||[]).length,4);
 assert.match(html,/Events scheduling is unavailable for this workspace or your current permissions./);assert.match(html,/Invited members must activate their accounts/);
});
test('rendered sidebar respects active invitations and disables only unimplemented destinations',async()=>{
 const workspace=await render('components/layout/SidebarGroup.vue',{group:studioNavigation[2],expanded:true,currentPath:'/employees/invitations',working:false});
 assert.match(workspace,/Crew/);assert.doesNotMatch(workspace,/aria-current="page"/);assert.doesNotMatch(workspace,/Coming Soon/);
 const studio=await render('components/layout/SidebarGroup.vue',{group:studioNavigation[3],expanded:true,currentPath:'/dashboard',working:false});assert.match(studio,/disabled/);assert.match(studio,/Coming Soon/);
 const team=await render('components/layout/SidebarGroup.vue',{group:studioNavigation[4],expanded:true,currentPath:'/employees/invitations',working:false});
 assert.equal((team.match(/aria-current="page"/g)||[]).length,1);assert.match(team,/Roles &amp; Permissions/);
});
test('the studio header contains a single icon toggle with an accessible name', async () => {
    const html = await render('components/layout/AppSidebar.vue', { agencyName: 'Test studio' });
    const header = html.match(/<header class="studio-sidebar-top">[\s\S]*?<\/header>/)?.[0];
    assert.match(header, /<button[^>]*studio-sidebar-collapse[^>]*aria-expanded="true"[^>]*aria-controls="studio-sidebar-navigation"[^>]*aria-label="Collapse sidebar"/);
    assert.equal((html.match(/class="[^"]*studio-sidebar-collapse"/g) || []).length, 1);
    assert.doesNotMatch(html, />Collapse sidebar</);
});
test('compact navigation exposes destinations even when their full-size group is folded', async () => {
    const props = { group: studioNavigation[1], expanded: false, currentPath: '/leads' };
    const compact = await render('components/layout/SidebarGroup.vue', { ...props, collapsed: true });
    assert.match(compact, /aria-label="SALES"/);
    assert.match(compact, /aria-current="page" aria-label="Leads"/);
    assert.doesNotMatch(compact, /studio-group-toggle|display:\s*none/);
    const expanded = await render('components/layout/SidebarGroup.vue', props);
    assert.match(expanded, /aria-expanded="false"/);
    assert.match(expanded, /display:\s*none/);
});
test('actual missing-logo branding escapes names and uses neutral initials',async()=>{
 const html=await render('components/layout/SidebarBrand.vue',{agencyId:'fixture',name:'Example <Studio>',role:'Photographer',collapsed:false,logoUrl:null});
 assert.match(html,/ES/);assert.match(html,/Example &lt;Studio&gt;/);assert.match(html,/Photographer/);assert.doesNotMatch(html,/<img/);assert.doesNotMatch(html,/Owner/);
});
test('mobile sidebar exposes dialog and close semantics without duplicating the desktop component',async()=>{
 const html=await render('components/layout/AppSidebar.vue',{agencyId:'fixture',agencyName:'Synthetic Studio',userName:'Synthetic Member',roles:[],capabilities:['dashboard.view'],mobileOpen:true,interactive:true});
 assert.match(html,/role="dialog"/);assert.match(html,/aria-modal="true"/);assert.match(html,/aria-label="Close navigation"/);assert.match(html,/aria-controls="studio-group-STUDIO"/);
});
