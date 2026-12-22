import assert from 'node:assert/strict';
import { test } from 'node:test';
import { validateEmployee, validateSettings, toggleGroup, workspacePath, listQuery } from '../../resources/js/features/administration/administration.js';
import { createIdentityApi } from '../../resources/js/services/identityApi.js';
import { useIdentitySession } from '../../resources/js/composables/useIdentitySession.js';
test('employee validation requires valid identity inputs and explicit role selection', () => {
 assert.deepEqual(validateEmployee({full_name:'Synthetic',email:'employee@example.test',role_ids:['role']}),{});
 assert.deepEqual(Object.keys(validateEmployee({full_name:'',email:'bad',role_ids:[]})),['full_name','email','role_ids']);
});
test('settings only accept provided timezone and currency choices', () => {
 const options={timezones:['UTC','Asia/Kolkata'],currencies:['INR','USD']};
 assert.deepEqual(validateSettings({name:'Studio',contact_email:'studio@pixera.in',timezone:'UTC',currency:''},options),{});
 assert.deepEqual(Object.keys(validateSettings({name:'',contact_email:'user@localhost',timezone:'Mars',currency:'ZZZ'},options)),['name','contact_email','timezone','currency']);
 assert.deepEqual(Object.keys(validateSettings({name:'Studio',contact_email:'invalid',timezone:'UTC',currency:''},options)),['contact_email']);
});
test('permission group changes preserve unrelated permissions and avoid duplicates', () => {
 assert.deepEqual(toggleGroup(['dashboard.view'],['roles.view','roles.create']),['dashboard.view','roles.view','roles.create']);
 assert.deepEqual(toggleGroup(['dashboard.view','roles.view'],['roles.view']),['dashboard.view']);
});
test('workspace navigation derives available destinations from server capabilities', () => {
 assert.equal(workspacePath('/dashboard',['agency.settings.view']),'/settings/agency');
 assert.equal(workspacePath('/roles',['employees.view']),'/employees');
 assert.equal(workspacePath('/roles',[]),'/agencies');
});
test('list filters encode data rather than interpolating unsafe query syntax', () => {
 assert.equal(listQuery({search:'A&B',role_id:'',page:2}),'search=A%26B&page=2');
});
test('private logo upload uses CSRF and browser-controlled multipart content type',async () => {
 const calls=[];
 const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=synthetic',fetchImpl:async(path,options)=>{
  calls.push([path,options]);return {ok:true,status:path.includes('csrf')?204:204,json:async()=>({})};
 }});
 await api.uploadLogo(new Blob(['synthetic'],{type:'image/png'}));
 assert.equal(calls[1][0],'/api/v1/agency/logo');
 assert.ok(calls[1][1].body instanceof FormData);
 assert.equal(calls[1][1].headers['Content-Type'],undefined);
 assert.equal(calls[1][1].headers['X-XSRF-TOKEN'],'synthetic');
});
test('an authorized settings-only member does not require dashboard permission on refresh',async () => {
 let dashboardCalls=0;
 const api={me:async()=>({data:{user:{id:1,name:'Synthetic'},context:{agency_id:'a'},workspace:{agency:{id:'a',name:'Studio'},roles:['Settings'],capabilities:['agency.settings.view']}}}),
 dashboard:async()=>{dashboardCalls++;throw Error('Must not request dashboard');}};
 const session=useIdentitySession({api,enabled:true,initialPath:'/settings/agency'});
 await session.restore();
 assert.equal(session.page.value,'/settings/agency');assert.equal(dashboardCalls,0);
 assert.equal(session.dashboard.value.agency.id,'a');
});
test('administration API failures preserve server field errors and never fake success',async () => {
 const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=synthetic',fetchImpl:async(path)=>path.includes('csrf')?{ok:true,status:204}:{ok:false,status:422,json:async()=>({message:'Invalid',errors:{administration:['Last administrator protected.']}})}});
 await assert.rejects(api.setEmployeeStatus('member',false),e=>e.status===422 && e.fields.administration.length===1);
});

test('administration writes bind to the last server-confirmed context and logout clears that guard',async () => {
 const calls=[];
 const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=synthetic',fetchImpl:async(path,options)=>{
  calls.push([path,options]);
  if(path==='/api/v1/me') return {ok:true,status:200,json:async()=>({data:{context:{agency_id:'server-agency'}}})};
  return {ok:true,status:204};
 }});
 await api.me();await api.updateSettings({name:'Studio'});
 assert.equal(calls.find(([path])=>path==='/api/v1/agency/settings')[1].headers['X-Pixera-Agency'],'server-agency');
 await api.logout();await api.updateSettings({name:'Stale'});
 assert.equal(calls.at(-1)[1].headers['X-Pixera-Agency'],undefined);
});
