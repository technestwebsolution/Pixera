import assert from 'node:assert/strict';
import {after,before,test} from 'node:test';
import {createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
import {createServer} from 'vite';
import vue from '@vitejs/plugin-vue';
import {createIdentityApi} from '../../resources/js/services/identityApi.js';
let server;
before(async()=>{server=await createServer({configFile:false,plugins:[vue()],appType:'custom',server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},logLevel:'error'});});
after(async()=>server?.close());

test('tenant availability presents each supported lifecycle without exposing infrastructure fields',async()=>{
 const {default:Panel}=await server.ssrLoadModule('/resources/js/components/layout/TenantAvailability.vue');
 for(const status of ['pending','provisioning','migrating','initializing','verifying','maintenance','failed','suspended','incompatible']){
  const html=await renderToString(createSSRApp(Panel,{tenant:{status,password:'synthetic-secret-must-not-render',database_name:'synthetic-infrastructure-must-not-render'}}));
  assert.match(html,/Check studio status/);assert.match(html,new RegExp('Status: '+status));assert.doesNotMatch(html,/synthetic-secret|synthetic-infrastructure/);
 }
});

test('business requests carry their agency recovery generation while control-plane refresh remains available',async()=>{
 const calls=[];
 const api=createIdentityApi({enabled:true,fetchImpl:async(path,init)=>{
  calls.push([path,init]);
  return new Response(JSON.stringify(path==='/api/v1/me'?{data:{context:{agency_id:'agency-a'},workspace:{agency:{id:'agency-a'},tenant:{generation:3,status:'ready'}}}}:{data:[]}),{status:200});
 }});
 await api.me();await api.clientsRequest('','GET',undefined,'agency-a');await api.me();
 assert.equal(calls[1][1].headers['X-Pixera-Tenant-Generation'],'3');
 assert.equal(calls[2][1].headers['X-Pixera-Tenant-Generation'],undefined);
});

test('late session metadata cannot downgrade a known recovery generation',async()=>{
 let generation=3;const calls=[];
 const api=createIdentityApi({enabled:true,fetchImpl:async(path,init)=>{
  calls.push([path,init]);return new Response(JSON.stringify({data:{context:{agency_id:'agency-a'},workspace:{agency:{id:'agency-a'},tenant:{generation}}}}),{status:200});
 }});
 await api.me();generation=1;await api.me();await api.projectsRequest('','GET',undefined,'agency-a');
 assert.equal(calls.at(-1)[1].headers['X-Pixera-Tenant-Generation'],'3');
});
