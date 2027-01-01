import assert from 'node:assert/strict';
import { before, after, test } from 'node:test';
import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { useIdentitySession } from '../../resources/js/composables/useIdentitySession.js';
import { visibleStudioNavigation, isStudioRouteActive } from '../../resources/js/components/layout/studioNavigation.js';
import { createIdentityApi } from '../../resources/js/services/identityApi.js';
import { leadPath, minorAmount, followStatus } from '../../resources/js/features/leads/format.js';

let server;
before(async () => { server=await createServer({configFile:false,plugins:[vue()],appType:'custom',
    server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},logLevel:'error'}); });
after(async()=>{await server?.close();});

test('Leads routes preserve the workspace and initial view loads at most two requests', async () => {
    const {default:Page}=await server.ssrLoadModule('/resources/js/features/leads/LeadsWorkspace.vue');
    for(const [page,expected] of [
        ['/leads',['board','summary']],['/leads?page=',['board','summary']],['/leads?view=table',['','summary']],
        ['/leads/follow-ups',['follow-ups','summary']],
        ['/leads/12345678-1234-1234-1234-123456789abc',['12345678-1234-1234-1234-123456789abc']],
    ]){
        const calls=[];
        const html = await renderToString(createSSRApp(Page,{page,agency:{id:'fixture'},capabilities:['leads.view','leads.create'],
            api:{leadsRequest:async endpoint=>{calls.push(endpoint);return {data:null};}}}));
        assert.equal(html.replace(/<!--.*?-->/g, '').includes('>New lead</button>'), !page.includes('12345678'), page);
        assert.deepEqual(calls.map(path=>path.split('?')[0]),expected,page);
        assert.doesNotMatch(html, /Contacted/);
        if (page === '/leads?page=') assert.equal(calls[0], 'board');
    }
});
test('Leads sidebar uses its own route and session navigation does not refetch identity',async()=>{
    const lead=visibleStudioNavigation(['leads.view']).flatMap(group=>group.items).find(link=>link.label==='Leads');
    assert.equal(lead.path,'/leads');
    assert.equal(isStudioRouteActive(lead,'/leads?view=table'),true);
    assert.equal(isStudioRouteActive(lead,'/leads/follow-ups'),true);
    let calls=0;
    const session=useIdentitySession({enabled:true,initialPath:'/leads?view=table',api:{
        me:async()=>{calls++;return {data:{user:{id:1},context:{agency_id:'fixture'},workspace:{agency:{id:'fixture'},capabilities:['leads.view'],onboarding:{}}}};},
    }});
    await session.restore();
    session.navigate('/leads/follow-ups?follow_status=overdue');
    assert.equal(session.page.value,'/leads/follow-ups?follow_status=overdue');
    assert.equal(calls,1);
    session.dispose();
});
test('lead transport binds the captured agency and rejects unsafe paths',async()=>{
    const calls=[];
    const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=fixture',fetchImpl:async(url,init)=>{calls.push([url,init]);return new Response(null,{status:204});}});
    await api.leadsRequest('','POST',{name:'Synthetic'},'agency-fixture');
    assert.equal(calls[1][1].headers['X-Pixera-Agency'],'agency-fixture');
    assert.equal(calls[1][1].credentials,'same-origin');
    assert.equal(calls[1][1].headers['X-XSRF-TOKEN'],'fixture');
    assert.throws(()=>api.leadsRequest('../auth/session','GET',null,'agency'));
});
test('money formatting uses Indian rupees and preserves null values',()=>{
    assert.equal(minorAmount('12345','INR'),'₹123.45');
    assert.equal(minorAmount('123','INR'),'₹1.23');
    assert.equal(minorAmount(null,'INR'),'—');
    assert.equal(minorAmount('12625','GBP'),'GBP 126.25');
    assert.equal(minorAmount('12625','JPY'),'JPY 12625');
    assert.equal(followStatus('2026-12-06','2026-12-07'),'Overdue');
    assert.equal(leadPath('/leads/../../employees'),false);
});
test('the lead form marks phone as required and explains empty lead sources',async()=>{
    const {default:Form}=await server.ssrLoadModule('/resources/js/features/leads/components/LeadForm.vue');
    const html=await renderToString(createSSRApp(Form,{fields:{name:['Enter a name.']},options:{profile:{currency:null},currencies:['GBP'],sources:{total:0,data:[]},members:{data:[],last_page:1}},editableAssignment:true}));
    assert.match(html,/Enter a name/);
    assert.match(html,/Phone number \(Required\)/);
    assert.match(html,/Email address \(Optional\)/);
    assert.match(html,/id="lead-phone"[^>]*required/);
    assert.doesNotMatch(html,/No contact method/);
    assert.doesNotMatch(html,/Select currency/);
    assert.match(html,/No active lead sources/);
    assert.match(html,/id="lead-name"/);
    assert.doesNotMatch(html, /Next follow-up date|lead-follow|Follow-up time/);
    assert.match(html, />Assignment</);
});

test('mounted Leads state debounces search and preserves errors, duplicate review and failed stage state', async () => {
    const { createRenderer, reactive, nextTick } = await import('vue');
    const { useLeadsWorkspace } = await import('../../resources/js/features/leads/composables/useLeadsWorkspace.js');
    const previousWindow = globalThis.window;
    globalThis.window = { addEventListener(){}, removeEventListener(){}, confirm:()=>false };
    const renderer=createRenderer({
        createElement:()=>({}),createText:()=>({}),createComment:()=>({}),insert(){},remove(){},
        setText(){},setElementText(){},parentNode:()=>null,nextSibling:()=>null,patchProp(){},
    });
    const calls=[], events=[];
    let fail=false, duplicate=false, state;
    const lead={id:'12345678-1234-1234-1234-123456789abc',name:'Synthetic',stage:'new',revision:1};
    const props=reactive({page:'/leads',agency:{id:'agency-fixture'},capabilities:['leads.view','leads.create'],
        api:{leadsRequest:async(endpoint,method='GET',body)=>{
            calls.push({endpoint,method,body});
            if(method!=='GET'&&fail)throw {message:'Source validation failure',status:422,fields:{name:['Invalid name']}};
            if(endpoint.startsWith('options'))return {data:{profile:{currency:null},sources:{data:[]},members:{data:[]}}};
            if(endpoint.startsWith('duplicates'))return {data:duplicate?[lead]:[]};
            if(endpoint==='summary')return {data:{today:'2026-12-07'}};
            if(method!=='GET')return {data:{lead}};
            return {data:{columns:{new:{data:[lead],total:1}}}};
        }}});
    const app=renderer.createApp({setup(){
        state=useLeadsWorkspace(props,(...args)=>events.push(args));
        return ()=>null;
    }});
    app.mount({});
    try{
        await nextTick();await new Promise(resolve=>setTimeout(resolve,0));
        assert.equal(calls.length,2);
        state.search.value='a';state.search.value='ab';state.search.value='abc';
        await nextTick();await new Promise(resolve=>setTimeout(resolve,340));
        assert.equal(events.filter(([event,value])=>event==='navigate'&&value.includes('search=abc')).length,1);
        await state.openForm();
        duplicate=true;
        const input={name:'Synthetic',phone:null,email:'synthetic@example.test'};
        await state.saveForm(input);
        assert.equal(state.drawer.value,true);
        assert.equal(state.duplicates.value.rows[0].id,lead.id);
        assert.equal(calls.filter(row=>row.method==='POST').length,0);
        fail=true;
        await state.saveForm(input,true);
        assert.equal(state.drawer.value,true);
        assert.equal(state.error.value,'Source validation failure');
        assert.deepEqual(state.fields.value.name,['Invalid name']);
        state.openAction('stage',lead,null,'meeting');
        await state.commitAction();
        assert.equal(lead.stage,'new');
        assert.equal(state.action.value,'stage');
        assert.equal(state.error.value,'Source validation failure');
        state.dirty(true);state.closeForm();
        assert.equal(state.drawer.value,true);
        fail=false;
        await state.saveForm(input,true);
        assert.equal(state.drawer.value,false);
        assert.equal(input.name,'Synthetic');
        let resolveOld;
        props.api.leadsRequest=async(endpoint)=>{
            if(endpoint==='board')return new Promise(resolve=>{resolveOld=resolve;});
            if(endpoint==='summary')return {data:{today:'2026-12-07'}};
            return {data:{data:[{name:'Fresh response'}],total:1}};
        };
        props.page='/leads?view=table';await nextTick();
        props.page='/leads';await nextTick();
        props.page='/leads?view=table';await nextTick();await new Promise(resolve=>setTimeout(resolve,0));
        resolveOld({data:{columns:{new:{data:[{name:'Obsolete response'}]}}}});
        await new Promise(resolve=>setTimeout(resolve,0));
        assert.equal(state.data.value.data[0].name,'Fresh response');

    } finally {
        app.unmount();
        globalThis.window=previousWindow;
    }
});

test('HTTP local origins can generate secure version four request keys without randomUUID', async () => {
    const { leadRequestKey } = await import('../../resources/js/features/leads/format.js');
    const random = { getRandomValues(bytes) { return bytes.fill(255); } };
    assert.equal(leadRequestKey(random), 'ffffffff-ffff-4fff-bfff-ffffffffffff');
    assert.equal(leadRequestKey({ randomUUID: () => 'native-key' }), 'native-key');
});
