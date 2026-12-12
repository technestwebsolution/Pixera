import test,{before,after} from 'node:test';import assert from 'node:assert/strict';import {createSSRApp,reactive,effectScope,nextTick} from 'vue';import {renderToString} from '@vue/server-renderer';import {createServer} from 'vite';import vue from '@vitejs/plugin-vue';
import {visibleStudioNavigation,isStudioRouteActive} from '../../resources/js/components/layout/studioNavigation.js';import {workspacePath} from '../../resources/js/features/administration/administration.js';import {settlementStatus,financialAmount} from '../../resources/js/features/payments/paymentsPresentation.js';import {createIdentityApi} from '../../resources/js/services/identityApi.js';import {useDashboardSummary} from '../../resources/js/features/dashboard/useDashboardSummary.js';
let server;before(async()=>{server=await createServer({configFile:false,plugins:[vue()],appType:'custom',server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},logLevel:'error'});});after(async()=>server?.close());
test('Payments mounts its authorized canonical route and removed sidebar placeholders stay absent',()=>{
 const links=visibleStudioNavigation(['payments.view']).flatMap(group=>group.items);const payment=links.find(link=>link.label==='Payments');assert.equal(payment.path,'/payments');assert.equal(isStudioRouteActive(payment,'/payments/pending?client_id=synthetic'),true);assert.equal(workspacePath('/payments/receipts',['payments.view']),'/payments/receipts');assert.notEqual(workspacePath('/payments',[]),'/payments');for(const label of ['Partners','AI Tokens','Projects'])assert.equal(links.some(link=>link.label===label),false);
});
test('disabled Payments mounts an honest unavailable page without business requests',async()=>{
 const {default:Page}=await server.ssrLoadModule('/resources/js/features/payments/PaymentsWorkspace.vue');let calls=0;
 const html=await renderToString(createSSRApp(Page,{page:'/payments?new=1',enabled:false,agency:{id:'fixture'},capabilities:['payments.view','payments.record'],api:{paymentsRequest:async()=>{calls++;return{data:{}};}}}));assert.match(html,/Payments unavailable/);assert.equal(calls,0);assert.doesNotMatch(html,/Coming Soon/);
});
test('settlement and currency presentation preserve real zeros and separate currency amounts',()=>{
 assert.equal(settlementStatus({received_minor:0,pending_minor:100}),'Unpaid');assert.equal(settlementStatus({received_minor:50,pending_minor:50}),'Partially Paid');assert.equal(settlementStatus({received_minor:100,pending_minor:0}),'Fully Paid');
 const formatted=financialAmount([{currency:'INR',pending_minor:100},{currency:'USD',pending_minor:200}],'pending_minor');assert.match(formatted,/₹/);assert.match(formatted,/USD/);assert.ok(formatted.includes(' · '));
});
test('payment transport binds the active agency generation and CSRF while rejecting unsafe document paths',async()=>{
 const calls=[];const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=synthetic',fetchImpl:async(path,options)=>{calls.push([path,options]);return new Response(null,{status:204});}});
 await api.paymentsRequest('','POST',{amount:'1.00'},'agency');assert.equal(calls[1][0],'/api/v1/payments');assert.equal(calls[1][1].headers['X-Pixera-Agency'],'agency');assert.equal(calls[1][1].headers['X-XSRF-TOKEN'],'synthetic');assert.equal(calls[1][1].credentials,'same-origin');assert.throws(()=>api.paymentsRequest('../auth','GET',undefined,'agency'));assert.throws(()=>api.paymentsBlob('../private','agency'));
});
test('Dashboard loads collection and outstanding totals independently of Shoots and Clients',async()=>{
 const calls=[];const props=reactive({agency:{id:'a',currency:'INR'},capabilities:['payments.view'],paymentsEnabled:true,clientsEnabled:false,bookingsEnabled:false,api:{paymentsRequest:async(...args)=>{calls.push(args);return {data:{currencies:[{currency:'INR',collected_minor:2500,pending_minor:7500}]}};}}});const scope=effectScope();const summary=scope.run(()=>useDashboardSummary(props));await nextTick();await Promise.resolve();assert.match(summary.values.value.revenue,/25/);assert.match(summary.values.value.pending,/75/);assert.equal(summary.states.value.revenue,'ready');summary.loadPeriod('Weekly');await Promise.resolve();assert.equal(calls.length,2);assert.match(calls[1][0],/Weekly/);scope.stop();
});
test('financial API failures do not display fake zero collections',async()=>{
 const scope=effectScope();const state=scope.run(()=>useDashboardSummary({agency:{id:'a'},capabilities:['payments.view'],paymentsEnabled:true,api:{paymentsRequest:async()=>{throw Error('Unavailable');}}}));await nextTick();await Promise.resolve();assert.equal(state.values.value.revenue,null);assert.equal(state.states.value.pending,'error');scope.stop();
});
