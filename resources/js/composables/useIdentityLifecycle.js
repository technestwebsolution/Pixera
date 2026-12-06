import { reactive, ref, computed } from 'vue';
import { validateSignIn } from '../features/auth/validateSignIn.js';
import { lifecycleMode, validateEstablishedPassword } from '../features/auth/identityLifecycle.js';
export function useIdentityLifecycle(props) {
 const mode = computed(() => lifecycleMode(props.page));
 const form = reactive({email:props.proof.email || '',password:'',password_confirmation:''});
 const busy = ref(false), checking = ref(false), errors = ref({}), message = ref(''), success = ref(false), identity = ref(null), signInPassword = ref('');
 let disposed = false;
 const requestMode = computed(() => mode.value === 'forgot-password' || (mode.value === 'verify-email' && !props.proof.hasFragment));
 const invalid = computed(() => !requestMode.value && !props.proof.valid);
 const blocked = computed(() => !props.enabled || (!requestMode.value && !props.proofApproved));
 async function restoreIdentity() {
  if(mode.value !== 'accept-invitation' || !props.enabled || invalid.value) return;
  checking.value = true;
  try { const result = await props.api.me(); if(!disposed) identity.value = result.data.user; }
  catch(failure) { if(!disposed && ![401,419].includes(failure.status)) message.value = failure.message; }
  finally { if(!disposed) checking.value = false; }
 }
 async function signIn() {
  if(busy.value || blocked.value) return;
  errors.value = validateSignIn(form.email,signInPassword.value);
  if(Object.values(errors.value).some(Boolean)) return;
  busy.value = true; message.value = '';
  try { const result = await props.api.login(form.email,signInPassword.value); if(!disposed) identity.value = result.data.user; }
  catch(failure) { if(!disposed) message.value = failure.message; }
  finally { signInPassword.value = ''; if(!disposed) busy.value = false; }
 }
 async function changeIdentity() {
  if(busy.value) return; busy.value = true;
  try { await props.api.logout(); if(!disposed) identity.value = null; }
  catch(failure) { if(!disposed) message.value = failure.message; }
  finally { if(!disposed) busy.value = false; }
 }
 async function submit() {
  if(busy.value || blocked.value || invalid.value || success.value) return;
  errors.value = {}; message.value = '';
  if(requestMode.value) { const result = validateSignIn(form.email,'validation-only'); if(result.email) errors.value.email = result.email; }
  if(['activate','reset-password'].includes(mode.value)) errors.value = validateEstablishedPassword(form.password,form.password_confirmation);
  if(Object.keys(errors.value).length) return;
  if(mode.value === 'accept-invitation' && !identity.value) { message.value = 'Sign in as the intended identity first.'; return; }
  busy.value = true;
  try {
   let response;
   if(mode.value === 'forgot-password') response = await props.api.requestPasswordReset(form.email);
   else if(mode.value === 'verify-email' && requestMode.value) response = await props.api.requestEmailVerification(form.email);
   else if(mode.value === 'verify-email') response = await props.api.verifyEmail(props.proof.verification_url);
   else if(mode.value === 'activate') response = await props.api.activateEmployee({invitation_id:props.proof.invitation_id,token:props.proof.token,password:form.password,password_confirmation:form.password_confirmation});
   else if(mode.value === 'reset-password') response = await props.api.resetPassword({email:props.proof.email,token:props.proof.token,password:form.password,password_confirmation:form.password_confirmation});
   else if(mode.value === 'accept-invitation') response = await props.api.acceptInvitation(props.proof.invitation_id,props.proof.token);
   else return;
   if(disposed) return;
   if(!response || typeof response.message !== 'string' || !response.message.trim()) throw new Error('The server returned an unexpected response. Please retry.');
   message.value = response.message;
   if(requestMode.value) message.value += props.deliveryMode === 'simulated' ? ' Simulation is enabled; no email was sent.' : ' Check your inbox if eligible; SMTP acceptance does not confirm recipient delivery.';
   else success.value = true;
  } catch(failure) {
   if(!disposed) {
    message.value = failure.status === 422 && !Object.keys(failure.fields || {}).some(key => ['password','password_confirmation'].includes(key)) ? 'This link is invalid, expired or unavailable. Request a new link or contact your agency administrator.' : failure.message;
    errors.value = failure.fields || {};
   }
  } finally { form.password = ''; form.password_confirmation = ''; if(!disposed) busy.value = false; }
 }
 function dispose() { disposed = true; form.password = ''; form.password_confirmation = ''; signInPassword.value = ''; }
 return {mode,form,busy,checking,errors,message,success,identity,signInPassword,requestMode,invalid,blocked,restoreIdentity,signIn,changeIdentity,submit,dispose};
}
