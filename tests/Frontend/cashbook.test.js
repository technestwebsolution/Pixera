import test from 'node:test';
import { expenseInput } from '../../resources/js/features/cashbook/expenseInput.js';
import assert from 'node:assert/strict';
import {createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
import {createServer} from 'vite';
import vue from '@vitejs/plugin-vue';
import {visibleStudioNavigation,isStudioRouteActive} from '../../resources/js/components/layout/studioNavigation.js';
import {workspacePath} from '../../resources/js/features/administration/administration.js';
import {createIdentityApi} from '../../resources/js/services/identityApi.js';

test('posting expenses omits currency and preserves grouped decimal precision and optional links', () => {
    const draft = { request_key: 'retry-key', event_id: '', payee: 'Cab', amount: '1,20,000.05',
        expense_date: '2026-12-09', method: 'card', category: 'travel', notes: '', currency: 'INR' };
    const body = expenseInput(draft);
    assert.equal(Object.hasOwn(body, 'currency'), false);
    assert.equal(body.amount, '120000.05');
    assert.equal(body.event_id, null);
    assert.equal(body.notes, null);
    assert.equal(expenseInput({ ...draft, event_id: 'event' }).event_id, 'event');
    assert.equal(expenseInput({ ...draft, amount: '1,2,3' }).amount, '1,2,3');
});

test('Cash Book sidebar and direct route require their capability',()=>{
 const link=visibleStudioNavigation(['cashbook.view']).flatMap(g=>g.items).find(i=>i.label==='Cash Book');
 assert.equal(link.path,'/cashbook');assert.equal(isStudioRouteActive(link,'/cashbook?method=cash'),true);
 assert.equal(workspacePath('/cashbook',['cashbook.view']),'/cashbook');assert.notEqual(workspacePath('/cashbook',[]),'/cashbook');
});
test('disabled Cash Book performs no financial reads and renders its availability state',async()=>{
 const server=await createServer({configFile:false,plugins:[vue()],appType:'custom',server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},logLevel:'error'});
 try{const {default:Page}=await server.ssrLoadModule('/resources/js/features/cashbook/CashBookWorkspace.vue');let calls=0;
 const html=await renderToString(createSSRApp(Page,{enabled:false,agency:{id:'synthetic'},capabilities:['cashbook.view'],api:{cashbookRequest:()=>{calls++;}}}));
 assert.match(html,/Cash Book unavailable/);assert.equal(calls,0);
 }finally{await server.close();}
});
test('Cash Book transport carries agency CSRF and rejects unsafe document routes',async()=>{
 const calls=[];const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=synthetic',fetchImpl:async(path,options)=>{calls.push([path,options]);return new Response(null,{status:204});}});
 await api.cashbookRequest('expenses','POST',{amount:'10.00'},'synthetic');
 assert.equal(calls[1][0],'/api/v1/cashbook/expenses');assert.equal(calls[1][1].headers['X-Pixera-Agency'],'synthetic');assert.equal(calls[1][1].headers['X-XSRF-TOKEN'],'synthetic');
 assert.throws(()=>api.cashbookBlob('../private','synthetic'));assert.throws(()=>api.cashbookRequest('../auth','GET',undefined,'synthetic'));
});
