<script setup>
import {computed,ref,reactive,onMounted,onBeforeUnmount,watch,nextTick} from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import { createWorkspaceHistory } from '../../composables/workspaceHistory.js';
import UiButton from '../../components/ui/UiButton.vue';
import UiCard from '../../components/ui/UiCard.vue';
import TextInput from '../../components/ui/TextInput.vue';
import LoadingIndicator from '../../components/ui/LoadingIndicator.vue';
import PixeraBrand from '../../components/layout/PixeraBrand.vue';
import PlatformLoginPage from './PlatformLoginPage.vue';
import {createPlatformApi,platformNavigation,platformMetricLabels} from './platformApi.js';
import {usePlatformConsole} from './usePlatformConsole.js';
const enabled=document.getElementById('app').dataset.platformEnabled==='true';
const api=createPlatformApi({enabled});
const platformHistory = createWorkspaceHistory(window, path => path.startsWith('/platform/') && path !== '/platform/login');
const state = usePlatformConsole({ api, enabled, initialPath: window.location.pathname,
    onNavigate: next => platformHistory.record(next, next === '/platform/login' ? null : 'platform'),
});
const {path,identity,data,members,busy,checking,error,notice,fields,logoutPending}=state;
const filters=reactive({search:'',status:'',sort:'created_at',direction:'desc',event:'',actor_user_id:'',agency_id:'',from:'',to:''});
const draft=reactive({}),dirty=ref(false),menu=ref(false),confirmation=ref(null),reason=ref(''),dialog=ref(null);
const target=computed(()=>path.value.match(/^\/platform\/agencies\/([^/]+)$/)?.[1]||null);
const can=permission=>identity.value?.capabilities.includes(permission);
const settings=computed(()=>path.value==='/platform/settings');
const payload=computed(()=>data.value?.data);
const rows=computed(()=>Array.isArray(data.value?.data)?data.value.data:[]);
const meta=computed(()=>data.value?.meta||data.value||{});
const navigation=computed(()=>platformNavigation.filter(([, ,cap])=>can(cap)));
watch(data,()=>{Object.keys(draft).forEach(k=>delete draft[k]);if(settings.value)for(const [key,value] of Object.entries(payload.value||{}))draft[key]=value??'';else if(target.value)for(const k of ['name','contact_email','phone','address_line_1','address_line_2','city','region','postal_code','country','timezone','currency'])draft[k]=payload.value?.[k]??'';dirty.value=false;});
function leave(){return !dirty.value||window.confirm('Discard unsaved changes?');}
const parent = computed(() => target.value ? '/platform/agencies' : navigation.value.find(([url]) => url === '/platform/dashboard' && path.value !== url)?.[0]);
function back() {
    if (!leave()) return;
    dirty.value = false;
    menu.value = false;
    confirmation.value = null;
    platformHistory.back('platform', parent.value, next => state.load(next));
}
function navigate(next){if(!leave())return;dirty.value=false;menu.value=false;confirmation.value=null;state.load(next);}
function filterInput(page=1){const input=path.value==='/platform/audit'?{event:filters.event,actor_user_id:filters.actor_user_id,agency_id:filters.agency_id,from:filters.from,to:filters.to}:{search:filters.search,status:filters.status,sort:filters.sort,direction:filters.direction};return {...input,page};}
function search(page=1){state.load(path.value,filterInput(page));}
async function save(){if(await state.mutate(settings.value?'/settings':'/agencies/'+target.value,'PATCH',{...draft},target.value))dirty.value=false;}
async function ask(action,row=null){confirmation.value={action,row,agency:target.value||row?.id};reason.value='';await nextTick();dialog.value?.showModal();}
function close(){dialog.value?.close();confirmation.value=null;reason.value='';}
async function confirm(){
 const c=confirmation.value;if(!c||reason.value.trim().length<5)return;
 const endpoint='/agencies/'+c.agency+(c.row?.userMembership?'/memberships/'+c.row.id:'')+'/'+c.action;
 if(await state.mutate(endpoint,'POST',{reason:reason.value},c.agency))close();
}
const editingMember=ref(null),memberDraft=reactive({display_name:'',contact_phone:'',role_ids:[],reason:''});
function editMember(row){editingMember.value={id:row.id,agency:target.value};Object.assign(memberDraft,{display_name:row.name,contact_phone:row.contact_phone||'',role_ids:row.roles.map(r=>r.id),reason:''});}
async function saveMember(){const selected=editingMember.value;if(!selected||selected.agency!==target.value)return;const input={...memberDraft};if(!can('platform.memberships.roles'))delete input.role_ids;if(await state.mutate('/agencies/'+selected.agency+'/memberships/'+selected.id,'PATCH',input,selected.agency))editingMember.value=null;}
watch(path,()=>editingMember.value=null);
function pop(){if(!leave()){window.history.pushState(null,'',path.value);return;}state.load(window.location.pathname);}
function beforeUnload(e){if(dirty.value){e.preventDefault();e.returnValue='';}}
window.addEventListener('popstate',pop);window.addEventListener('beforeunload',beforeUnload);
onMounted(()=>state.load());
onBeforeUnmount(()=>{state.dispose();window.removeEventListener('popstate',pop);window.removeEventListener('beforeunload',beforeUnload);});
</script>
<template>
<main v-if="logoutPending" class="session-loading"><p role="alert">{{error||'Signing out…'}}</p><UiButton :loading="busy" @click="state.logout">Retry sign out</UiButton></main>
<main v-else-if="checking" class="session-loading" role="status"><LoadingIndicator/>Checking platform authority…</main>
<PlatformLoginPage v-else-if="!enabled||!identity||path==='/platform/login'" :enabled="enabled" :busy="busy" :error="error" @submit="state.login"/>
<div v-else class="dashboard platform-console"><aside class="sidebar" :class="{'sidebar-open':menu}"><div class="sidebar-brand"><PixeraBrand light/></div><p class="nav-label">PLATFORM</p><nav aria-label="Platform navigation"><UiButton v-for="[url,label] in navigation" :key="url" variant="ghost" class="nav-item" :aria-current="path.startsWith(url)?'page':undefined" @click="navigate(url)">{{label}}</UiButton></nav><UiButton variant="secondary" @click="menu=false">Close navigation</UiButton></aside>
<div class="dashboard-main"><header class="dashboard-header"><div><UiButton variant="secondary" class="mobile-menu" :aria-expanded="menu" @click="menu=!menu">Menu</UiButton><UiButton v-if="parent || platformHistory.hasPrevious('platform')" variant="outline" class="studio-back" :disabled="busy" @click="back"><AppIcon name="back" />Back</UiButton><h1>Platform Administration</h1></div><div class="header-context"><span>{{identity.user.name}}</span><UiButton :loading="busy" @click="leave()&&state.logout()">Sign out</UiButton></div></header><main class="dashboard-content">
<p v-if="error" role="alert" class="error-callout">{{error}}</p><p v-if="notice" role="status" class="success-callout">{{notice}}</p><div v-if="Object.keys(fields).length" role="alert"><p v-for="(messages,key) in fields" :key="key">{{key}}: {{messages.join(' ')}}</p></div>
<template v-if="path==='/platform/dashboard'&&payload"><div class="platform-metrics"><UiCard v-for="(value,key) in payload.metrics" :key="key"><p class="muted">{{platformMetricLabels[key]}}</p><h2>{{value}}</h2></UiCard></div><UiCard><h2>Recent agency registrations</h2><p v-if="!payload.recent_agencies.length">No agencies registered yet.</p><p v-for="agency in payload.recent_agencies" :key="agency.id">{{agency.name}} · {{agency.status}} · {{agency.created_at}}</p><h2 v-if="payload.recent_activity?.length">Recent platform activity</h2><p v-for="event in payload.recent_activity||[]" :key="event.event+event.created_at">{{event.event}} · {{event.created_at}}</p><UiButton v-if="can('platform.agencies.view')" @click="navigate('/platform/agencies')">Manage agencies</UiButton></UiCard></template>
<UiCard v-else-if="settings&&payload"><h2>Platform settings</h2><p class="muted">Default timezone and currency apply only to future agencies.</p><form @submit.prevent="save" @input="dirty=true"><TextInput v-for="key in ['display_name','support_email','support_phone','default_timezone','default_currency']" :id="'platform-'+key" :key="key" v-model="draft[key]" :label="key.replaceAll('_',' ')" :error="fields[key]?.[0]"/><UiButton v-if="can('platform.settings.update')" type="submit" :loading="busy">Save settings</UiButton><UiButton variant="secondary" :disabled="busy" @click="state.load(path)">Reset</UiButton></form></UiCard>
<template v-else-if="target&&payload"><UiCard><h2>{{payload.name}}</h2><p>{{payload.id}} · {{payload.status}} · Registered {{payload.created_at}}</p><p>{{payload.memberships_count}} agency memberships</p><form @submit.prevent="save" @input="dirty=true"><TextInput v-for="key in Object.keys(draft)" :id="'agency-'+key" :key="key" v-model="draft[key]" :label="key.replaceAll('_',' ')" :error="fields[key]?.[0]"/><UiButton v-if="can('platform.agencies.update')" type="submit" :loading="busy">Save profile</UiButton><UiButton variant="secondary" :disabled="busy" @click="state.load(path)">Cancel changes</UiButton></form><UiButton v-if="payload.status==='active'&&can('platform.agencies.suspend')" @click="ask('suspend')">Suspend agency</UiButton><UiButton v-if="payload.status==='suspended'&&can('platform.agencies.reactivate')" @click="ask('reactivate')">Reactivate agency</UiButton></UiCard>
<UiCard><h2>Agency roles</h2><p v-for="role in payload.roles||[]" :key="role.id">{{role.name}} · {{role.status}}</p></UiCard>
<UiCard v-if="members"><h2>Target-agency memberships</h2><div class="admin-table-wrap"><table><thead><tr><th>Member</th><th>Roles</th><th>Status</th><th>Actions</th></tr></thead><tbody><tr v-for="member in members.data" :key="member.id"><td>{{member.name}}<br/>{{member.email}}<br/>{{member.contact_phone}}</td><td>{{member.roles.map(r=>r.name).join(', ')}}</td><td>{{member.status}} · {{member.onboarding_status}}<br/>{{member.joined_at}}</td><td><UiButton v-if="can('platform.memberships.update')&&payload.status==='active'" variant="secondary" @click="editMember(member)">Edit membership</UiButton><UiButton v-if="can('platform.memberships.status')&&payload.status==='active'&&(member.status==='active'||member.onboarding_status==='ready')" variant="secondary" @click="ask(member.status==='active'?'deactivate':'activate',{...member,userMembership:true})">{{member.status==='active'?'Deactivate':'Activate'}}</UiButton></td></tr></tbody></table></div><UiButton v-if="members.meta?.current_page>1" variant="secondary" @click="state.loadMembers(members.meta.current_page-1)">Previous members</UiButton><UiButton v-if="members.meta?.current_page<members.meta?.last_page" variant="secondary" @click="state.loadMembers(members.meta.current_page+1)">Next members</UiButton></UiCard>
<UiCard v-if="editingMember"><h2>Edit target membership</h2><form @submit.prevent="saveMember"><TextInput id="member-display" v-model="memberDraft.display_name" label="Agency display name"/><TextInput id="member-phone" v-model="memberDraft.contact_phone" label="Agency contact phone"/><fieldset v-if="can('platform.memberships.roles')"><legend>Active agency roles</legend><label v-for="role in (payload.roles||[]).filter(r=>r.status==='active')" :key="role.id"><input v-model="memberDraft.role_ids" type="checkbox" :value="role.id"/>{{role.name}}</label></fieldset><TextInput id="member-reason" v-model="memberDraft.reason" label="Reason" required minlength="5" maxlength="500"/><UiButton type="submit" :loading="busy">Save membership</UiButton><UiButton variant="secondary" @click="editingMember=null">Cancel</UiButton></form></UiCard>
<UiCard v-if="payload.tenant"><h2>Studio database</h2><p>Status: {{payload.tenant.status}} · Schema {{payload.tenant.schema_version}}</p><p>Last verification: {{payload.tenant.last_verified_at||'Pending'}}</p><p>Last backup: {{payload.tenant.last_backup_at||'Not recorded'}}</p><UiButton v-if="payload.tenant.status==='failed'&&can('platform.agencies.update')" variant="secondary" @click="ask('tenant/retry')">Retry studio setup</UiButton></UiCard><UiCard v-if="can('platform.audit.view')"><h2>Recent agency activity</h2><p v-if="!payload.agency_activity?.length">No agency activity recorded.</p><p v-for="event in payload.agency_activity||[]" :key="event.id">{{event.event}} · Actor {{event.actor_user_id}} · {{event.created_at}}</p></UiCard><UiCard v-if="can('platform.audit.view')"><h2>Recent platform activity for this agency</h2><p v-if="!payload.recent_activity?.length">No platform activity recorded.</p><p v-for="event in payload.recent_activity||[]" :key="event.id">{{event.event}} · {{event.created_at}} · {{JSON.stringify(event.changes)}}</p></UiCard></template>
<UiCard v-else-if="data"><h2>{{path==='/platform/audit'?'Platform audit history':'Agencies'}}</h2><form @submit.prevent="search(1)"><template v-if="path==='/platform/agencies'"><TextInput id="agency-search" v-model="filters.search" label="Search name, identifier or contact email"/></template><template v-else><TextInput v-for="key in ['event','actor_user_id','agency_id','from','to']" :id="'audit-'+key" :key="key" v-model="filters[key]" :label="key.replaceAll('_',' ')" :type="['from','to'].includes(key)?'date':'text'"/></template><UiButton type="submit" :loading="busy">Search</UiButton></form><p v-if="!rows.length" class="admin-empty">No matching records.</p><div v-else class="admin-table-wrap"><table v-if="path==='/platform/agencies'"><thead><tr><th>Studio</th><th>Contact</th><th>Memberships</th><th>Registered</th><th>Status</th><th>Action</th></tr></thead><tbody><tr v-for="agency in rows" :key="agency.id"><td>{{agency.name}}<br/>{{agency.id}}</td><td>{{agency.contact_email}}<br/>{{agency.phone}}</td><td>{{agency.memberships_count}}</td><td>{{agency.created_at}}</td><td>{{agency.status}}</td><td><UiButton variant="secondary" @click="navigate('/platform/agencies/'+agency.id)">View agency</UiButton></td></tr></tbody></table><table v-else><thead><tr><th>Action</th><th>Actor</th><th>Agency</th><th>Target</th><th>Changes</th><th>Time</th></tr></thead><tbody><tr v-for="event in rows" :key="event.id"><td>{{event.event}}</td><td>{{event.actor_user_id}}</td><td>{{event.agency_id||'Platform'}}</td><td>{{event.target_type}} {{event.target_reference}}</td><td>{{JSON.stringify(event.changes)}}</td><td>{{event.created_at}}</td></tr></tbody></table></div><UiButton variant="secondary" :disabled="busy||meta.current_page<=1" @click="search(meta.current_page-1)">Previous</UiButton><span> Page {{meta.current_page||1}} of {{meta.last_page||1}} </span><UiButton variant="secondary" :disabled="busy||meta.current_page>=meta.last_page" @click="search(meta.current_page+1)">Next</UiButton></UiCard>
</main></div><dialog ref="dialog" class="platform-dialog" @cancel="close"><form @submit.prevent="confirm"><h2>Confirm {{confirmation?.action}}</h2><p>The target agency and historical records are preserved. This operation will be audited.</p><TextInput id="platform-reason" v-model="reason" label="Reason" required minlength="5" maxlength="500"/><UiButton type="submit" :loading="busy" :disabled="reason.trim().length<5">Confirm</UiButton><UiButton variant="secondary" :disabled="busy" @click="close">Cancel</UiButton></form></dialog></div>
</template>
