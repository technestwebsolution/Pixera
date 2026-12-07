import assert from 'node:assert/strict';
import { test } from 'node:test';
import { takeLifecycleProof, validateEstablishedPassword, deliveryDescription, isLifecyclePath } from '../../resources/js/features/auth/identityLifecycle.js';
import { useIdentityLifecycle } from '../../resources/js/composables/useIdentityLifecycle.js';
import { useIdentitySession } from '../../resources/js/composables/useIdentitySession.js';
import { createIdentityApi, IdentityApiError } from '../../resources/js/services/identityApi.js';
const token='a'.repeat(64), invitation='00000000-0000-4000-8000-000000000001';
function props(overrides={}) { return {api:{activateEmployee:async()=>({message:'Activated.'})},page:'/activate',proof:{valid:true,hasFragment:true,token,invitation_id:invitation},enabled:true,proofApproved:true,deliveryMode:'smtp',...overrides}; }
test('activation reads proof only from fragment and removes it from browser history immediately',()=>{
 const calls=[];const proof=takeLifecycleProof({pathname:'/activate',hash:'#invitation='+invitation+'&token='+token},{replaceState:(...args)=>calls.push(args)});
 assert.equal(proof.valid,true);assert.equal(proof.token,token);assert.deepEqual(calls,[[null,'','/activate']]);
});
test('reset links preserve intended email in memory without querying or storing it',()=>{
 const proof=takeLifecycleProof({pathname:'/reset-password',hash:'#email=employee%40example.test&token='+token},{replaceState:()=>{}});
 assert.equal(proof.email,'employee@example.test');assert.equal(proof.valid,true);
});
test('malformed and missing links fail validation without inventing a secret',()=>{
 const proof=takeLifecycleProof({pathname:'/accept-invitation',hash:'#invitation=forged&token=bad'},{replaceState:()=>{}});
 assert.equal(proof.valid,false);
 assert.equal(takeLifecycleProof({pathname:'/activate',hash:''},{replaceState:()=>{}}).valid,false);
});
test('verification accepts only expected relative signed-link shapes in memory',()=>{
 const signed='/verify-email/7/'+'a'.repeat(40)+'?nonce='+token+'&expires=123&signature=synthetic';
 const proof=takeLifecycleProof({pathname:'/verify-email',hash:'#verification='+encodeURIComponent(signed)},{replaceState:()=>{}});
 assert.equal(proof.verification_url,signed);assert.equal(proof.valid,true);
 const invalid=takeLifecycleProof({pathname:'/verify-email',hash:'#verification='+encodeURIComponent('https://foreign.example/verify')},{replaceState:()=>{}});
 assert.equal(invalid.valid,false);
});
test('password establishment applies confirmation and existing byte limits without transforming contents',()=>{
 assert.deepEqual(validateEstablishedPassword(' synthetic-employee-password ',' synthetic-employee-password '),{});
 assert.ok(validateEstablishedPassword('short','short').password);
 assert.ok(validateEstablishedPassword('a'.repeat(73),'a'.repeat(73)).password);
 assert.ok(validateEstablishedPassword('synthetic-employee-password','different').password_confirmation);
});
test('delivery language never equates simulation or SMTP acceptance with identity proof',()=>{
 assert.match(deliveryDescription('simulated'),/no email or identity proof/);
 assert.match(deliveryDescription('transport_accepted'),/unconfirmed/);
 assert.match(deliveryDescription('failed'),/unknown/);
});
test('disabled operational or proof gates prevent credential submission',async()=>{
 let calls=0;
 for(const flags of [{enabled:false},{proofApproved:false}]) {
  const flow=useIdentityLifecycle(props({...flags,api:{activateEmployee:async()=>{calls++;}}}));
  flow.form.password='synthetic-employee-password';flow.form.password_confirmation='synthetic-employee-password';await flow.submit();
 }
 assert.equal(calls,0);
});
test('actual activation success is shown only after the backend completes and passwords are cleared',async()=>{
 let finish;const pending=new Promise(resolve=>{finish=resolve;});
 const flow=useIdentityLifecycle(props({api:{activateEmployee:async()=>pending}}));
 flow.form.password='synthetic-employee-password';flow.form.password_confirmation='synthetic-employee-password';
 const request=flow.submit();assert.equal(flow.busy.value,true);assert.equal(flow.success.value,false);
 finish({message:'Activated.'});await request;
 assert.equal(flow.success.value,true);assert.equal(flow.busy.value,false);assert.equal(flow.form.password,'');assert.equal(flow.form.password_confirmation,'');
});
test('duplicate activation submits do not create duplicate requests',async()=>{
 let finish,calls=0;const pending=new Promise(resolve=>{finish=resolve;});
 const flow=useIdentityLifecycle(props({api:{activateEmployee:async()=>{calls++;return pending;}}}));
 flow.form.password='synthetic-employee-password';flow.form.password_confirmation='synthetic-employee-password';
 const first=flow.submit();await flow.submit();assert.equal(calls,1);finish({message:'Activated.'});await first;
});
test('backend validation and invalid-link failures never create success',async()=>{
 const flow=useIdentityLifecycle(props({api:{activateEmployee:async()=>{throw new IdentityApiError(422,'Invalid',{token:['Unavailable.']});}}}));
 flow.form.password='synthetic-employee-password';flow.form.password_confirmation='synthetic-employee-password';await flow.submit();
 assert.equal(flow.success.value,false);assert.match(flow.message.value,/invalid, expired/);assert.equal(flow.form.password,'');
});
test('late completions cannot restore a disposed activation page',async()=>{
 let finish;const pending=new Promise(resolve=>{finish=resolve;});
 const flow=useIdentityLifecycle(props({api:{activateEmployee:async()=>pending}}));
 flow.form.password='synthetic-employee-password';flow.form.password_confirmation='synthetic-employee-password';
 const request=flow.submit();flow.dispose();finish({message:'Activated.'});await request;
 assert.equal(flow.success.value,false);assert.equal(flow.form.password,'');
});
test('invitation acceptance requires sign-in and a separate explicit acceptance',async()=>{
 let accepted=0,logins=0;
 const flow=useIdentityLifecycle(props({page:'/accept-invitation',api:{login:async()=>{logins++;return {data:{user:{id:7,email:'employee@example.test'}}};},acceptInvitation:async()=>{accepted++;return {message:'Accepted.'};}}}));
 await flow.submit();assert.equal(accepted,0);
 flow.form.email='employee@example.test';flow.signInPassword.value='synthetic-existing-short';
 await flow.signIn();assert.equal(logins,1);assert.equal(accepted,0);assert.equal(flow.signInPassword.value,'');
 await flow.submit();assert.equal(accepted,1);assert.equal(flow.success.value,true);
});
test('simulated recovery requests report no email and never produce an activation success',async()=>{
 const flow=useIdentityLifecycle(props({page:'/forgot-password',proof:{hasFragment:false},proofApproved:false,deliveryMode:'simulated',api:{requestPasswordReset:async()=>({message:'If eligible, processed.'})}}));
 flow.form.email='employee@example.test';await flow.submit();
 assert.match(flow.message.value,/no email was sent/);assert.equal(flow.success.value,false);
});
test('public lifecycle pages do not invoke identity restoration or reveal dashboard content',async()=>{
 let calls=0;
 const session=useIdentitySession({enabled:true,initialPath:'/reset-password',api:{me:async()=>{calls++;}}});
 await session.restore();assert.equal(calls,0);assert.equal(session.checking.value,false);assert.equal(session.page.value,'/reset-password');assert.equal(session.dashboard.value,null);
 assert.equal(isLifecyclePath('/verify-email/7/'+'a'.repeat(40)),true);
});
test('reset and verification API requests use CSRF body fields rather than token URLs',async()=>{
 const calls=[];
 const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=synthetic',fetchImpl:async(path,options)=>{calls.push([path,options]);return {ok:true,status:204};}});
 await api.resetPassword({email:'employee@example.test',token,password:'synthetic-password',password_confirmation:'synthetic-password'});
 await api.verifyEmail('/verify-email/7/synthetic?signature=synthetic');
 const mutations=calls.filter(([path])=>!path.includes('csrf-cookie'));
 assert.equal(mutations[0][0],'/api/v1/auth/password/reset');assert.equal(mutations[1][0],'/api/v1/auth/email/verify');
 assert.equal(mutations[0][1].headers['X-XSRF-TOKEN'],'synthetic');assert.equal(mutations[0][1].credentials,'same-origin');
 assert.equal(JSON.parse(mutations[0][1].body).token,token);
});

test('unexpected successful HTTP payloads do not produce a false activation confirmation',async()=>{
 const flow=useIdentityLifecycle(props({api:{activateEmployee:async()=>({})}}));
 flow.form.password='synthetic-employee-password';flow.form.password_confirmation='synthetic-employee-password';
 await flow.submit();
 assert.equal(flow.success.value,false);assert.match(flow.message.value,/unexpected response/);assert.equal(flow.form.password,'');
});
