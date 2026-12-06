<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue';
import { deliveryDescription } from '../../auth/identityLifecycle.js';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import SettingsPanel from '../components/SettingsPanel.vue';
import EmployeeForm from '../components/EmployeeForm.vue';
import RoleForm from '../components/RoleForm.vue';
import GoogleDriveSettingsCard from '../components/GoogleDriveSettingsCard.vue';
const props = defineProps({ api: Object, storageApi: { type: Object, default: null }, page: String, capabilities: Array });
const emit = defineEmits(['navigate','expired','dirty','refresh']);
const rows = ref([]), roles = ref([]), permissions = ref([]), settings = ref(null), options = ref(null), meta = ref(null);
const loading = ref(true), busy = ref(false), message = ref(''), error = ref(''), errors = ref({}), editing = ref(null), invitationForm = ref(false), confirmation = ref(null);
const filters = ref({ search:'', status:'', role_id:'', page:1, per_page:20 });
let ticket = 0;
const kind = computed(() => props.page.startsWith('/settings') ? 'settings' : props.page.startsWith('/roles') ? 'roles' : props.page.includes('invitations') ? 'invitations' : 'employees');
const creating = computed(() => props.page.endsWith('/create'));
const can = key => props.capabilities.includes(key);
function failure(reason) { error.value = reason.message; errors.value = reason.fields || {}; if ([401,409,419].includes(reason.status)) emit('expired'); }
async function load(reset = false) {
 const current = ++ticket; loading.value = true; error.value = '';
 if (reset) { filters.value = { search:'', status:'', role_id:'', page:1, per_page:20 }; editing.value = null; invitationForm.value = false; }
 try {
  const result = kind.value === 'settings' ? await props.api.settings() : await props.api.list(kind.value, filters.value);
  if (current !== ticket) return;
  if (kind.value === 'settings') { settings.value = result.data; options.value = result.options; } else { rows.value = result.data; meta.value = result.meta; }
  if (can('roles.view')) {
   const result = await props.api.list('roles', { per_page:100 });
   if (current !== ticket) return;
   roles.value = result.data;
  }
  if (kind.value === 'roles' && (creating.value || can('roles.update'))) {
   const result = await props.api.permissions(); if (current !== ticket) return; permissions.value = result.data;
  }
 } catch(reason) { if (current === ticket) failure(reason); }
 finally { if (current === ticket) loading.value = false; }
}
async function run(operation, success, after) {
 if (busy.value) return;
 busy.value = true; error.value = ''; errors.value = {}; message.value = '';
 try { await operation(); message.value = success; confirmation.value = null; editing.value = null; invitationForm.value = false; if (after) after(); else await load(); emit('refresh', success); }
 catch(reason) { failure(reason); }
 finally { busy.value = false; }
}
function saveEmployee(input) {
 if (editing.value) run(() => props.api.updateEmployee(editing.value.id,input),'Membership updated.');
 else run(() => props.api.createEmployee(input,kind.value === 'invitations'),'Onboarding recorded. Check the invitation delivery and acceptance status.',() => emit('navigate',kind.value === 'invitations' ? '/employees/invitations' : '/employees'));
}
function saveRole(input) {
 if (editing.value) {
  confirmation.value = { message:'Update this role? Permission changes take effect at the next protected request. Last-administrator safeguards apply.', action:() => run(() => props.api.saveRole(input,editing.value.id),'Role updated.') };
 } else run(() => props.api.saveRole(input),'Role created.',() => emit('navigate','/roles'));
}
function confirm(message, action) { confirmation.value = { message, action }; }
function resetForm() { editing.value = null; invitationForm.value = false; errors.value = {}; if (creating.value) emit('navigate',kind.value === 'roles' ? '/roles' : '/employees'); }
function changePage(page) { filters.value.page = page; load(); }
watch(() => props.page, () => { message.value = ''; load(true); }, { immediate:true });
onBeforeUnmount(() => { ticket++; emit('dirty',false); });
</script>
<template>
 <div class="admin-workspace"><div class="admin-heading"><div><p class="eyebrow">YOUR WORKSPACE</p><h2>{{ kind === 'settings' ? 'Agency settings' : kind === 'roles' ? 'Roles and permissions' : kind === 'invitations' ? 'Employee invitations' : 'Employees' }}</h2><p>Current agency only. Changes require your active membership and permissions.</p></div><div class="admin-actions">
 <template v-if="kind === 'employees' && !creating && !editing"><UiButton v-if="can('employees.create') && can('roles.assign') && can('roles.view')" @click="emit('navigate','/employees/create')">Add employee</UiButton><UiButton v-if="can('employees.invite')" variant="secondary" @click="emit('navigate','/employees/invitations')">Invitations</UiButton></template>
 <UiButton v-if="kind === 'roles' && !creating && !editing && can('roles.create')" @click="emit('navigate','/roles/create')">Create role</UiButton>
 <UiButton v-if="kind === 'invitations' && can('roles.assign') && can('roles.view')" @click="invitationForm = !invitationForm">Invite employee</UiButton>
 </div></div>
 <p v-if="message" role="status" class="success-callout">{{ message }}</p><div v-if="error" class="error-callout" role="alert"><p>{{ error }}</p><p v-for="(items,key) in errors" :key="key">{{ items.join(' ') }}</p><UiButton variant="secondary" :disabled="busy" @click="load()">Reload</UiButton></div>
 <div v-if="loading" class="admin-loading" role="status"><LoadingIndicator />Loading agency data…</div>
 <template v-else-if="!error || rows.length || settings">
 <UiCard v-if="kind === 'settings' && settings"><SettingsPanel :key="JSON.stringify(settings)" :data="settings" :options="options" :busy="busy" :errors="errors" :can-edit="can('agency.settings.update')" @dirty="emit('dirty',$event)" @save="input => run(() => api.updateSettings(input),'Agency settings saved.')" @upload="file => run(() => api.uploadLogo(file),'Logo uploaded.')" @remove-logo="confirm('Remove this agency logo?',() => run(() => api.removeLogo(),'Logo removed.'))" /></UiCard>
 <UiCard v-if="kind === 'settings' && settings && storageApi"><GoogleDriveSettingsCard :storage-api="storageApi" :can-view="can('agency.settings.view')" :can-manage="can('agency.settings.update')" /></UiCard>
 <UiCard v-else-if="(kind === 'employees' && (creating || editing)) || (kind === 'invitations' && invitationForm)"><EmployeeForm :key="editing?.id || page" :employee="editing" :invitation="kind === 'invitations'" :roles="roles" :can-assign="can('roles.assign')" :can-edit="!editing || can('employees.update')" :busy="busy" :errors="errors" @save="saveEmployee" @cancel="resetForm" /></UiCard>
 <UiCard v-else-if="kind === 'roles' && (creating || editing)"><RoleForm :key="editing?.id || page" :role="editing" :permissions="permissions" :capabilities="capabilities" :busy="busy" :errors="errors" @save="saveRole" @cancel="resetForm" /></UiCard>
 <UiCard v-else><form v-if="kind === 'employees' || kind === 'invitations'" class="admin-toolbar" @submit.prevent="filters.page = 1; load()"><TextInput v-if="kind === 'employees'" id="employee-search" v-model="filters.search" label="Search name or email" /><UiSelect id="employee-status" v-model="filters.status" label="Status"><option value="">All statuses</option><template v-if="kind === 'employees'"><option value="active">Active</option><option value="suspended">Suspended</option><option value="removed">Removed</option></template><template v-else><option v-for="status in ['pending','expired','revoked','accepted']" :key="status" :value="status">{{ status }}</option></template></UiSelect><UiSelect v-if="kind === 'employees' && roles.length" id="role-filter" v-model="filters.role_id" label="Role"><option value="">All roles</option><option v-for="role in roles" :key="role.id" :value="role.id">{{ role.name }}</option></UiSelect><UiButton type="submit" variant="secondary" :disabled="busy">Apply filters</UiButton></form>
 <div v-if="rows.length" class="table-scroll" tabindex="0" aria-label="Agency records"><table class="admin-table"><thead><tr><template v-if="kind === 'employees'"><th>Employee</th><th>Roles</th><th>Membership / onboarding</th><th>Joined</th></template><template v-else-if="kind === 'roles'"><th>Role</th><th>Permissions</th><th>Members</th><th>Status</th></template><template v-else><th>Recipient</th><th>Roles</th><th>Status / delivery</th><th>Expires</th></template><th>Actions</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id">
 <template v-if="kind === 'employees'"><td><strong>{{ row.name }}</strong><small>{{ row.email }}</small><small>{{ row.contact_phone }}</small></td><td>{{ row.roles.map(role => role.name).join(', ') || 'None assigned' }}</td><td><span class="status-pill">{{ row.status }}</span><small>{{ row.onboarding_status }}</small><small v-if="row.invitation_status">Invitation: {{ row.invitation_status }}</small></td><td>{{ new Date(row.joined_at).toLocaleDateString() }}</td></template>
 <template v-else-if="kind === 'roles'"><td><strong>{{ row.name }}</strong><small>{{ row.description }}</small></td><td><details><summary>{{ row.permission_keys.length }} permissions</summary><ul><li v-for="key in row.permission_keys" :key="key">{{ key }}</li></ul></details></td><td>{{ row.members_count }}</td><td>{{ row.status }}</td></template>
 <template v-else><td><strong>{{ row.recipient_name }}</strong><small>{{ row.recipient_email }}</small></td><td>{{ row.roles.map(role => role.name).join(', ') }}</td><td><span class="status-pill">{{ row.status }}</span><small>{{ deliveryDescription(row.delivery_status) }}<span v-if="row.status === 'pending'"> · {{ row.acceptance_available ? 'Link issued; current eligibility is checked on acceptance' : 'Acceptance awaiting approved proof or delivery' }}</span></small></td><td>{{ new Date(row.expires_at).toLocaleString() }}</td></template>
 <td><div class="admin-actions"><template v-if="kind === 'employees'"><UiButton variant="secondary" :disabled="busy" @click="editing = row; errors = {}">{{ can('employees.update') ? 'Details / edit' : 'Details' }}</UiButton><UiButton v-if="row.status === 'active' && can('employees.deactivate')" variant="secondary" :disabled="busy" @click="confirm('Deactivate this agency membership? Other agencies are unaffected.',() => run(() => api.setEmployeeStatus(row.id,false),'Membership deactivated.'))">Deactivate</UiButton><UiButton v-else-if="row.status !== 'active' && row.onboarding_status === 'ready' && can('employees.update')" variant="secondary" :disabled="busy" @click="confirm('Activate this membership?',() => run(() => api.setEmployeeStatus(row.id,true),'Membership activated.'))">Activate</UiButton></template>
 <template v-else-if="kind === 'roles'"><UiButton v-if="can('roles.update')" variant="secondary" :disabled="busy" @click="editing = row; errors = {}">Edit</UiButton><UiButton v-if="can('roles.delete')" variant="secondary" :disabled="busy || row.members_count > 0" @click="confirm('Delete this unused role? Assigned and historical roles are protected.',() => run(() => api.deleteRole(row.id),'Role deleted.'))">Delete</UiButton></template>
 <template v-else-if="['pending','expired'].includes(row.status)"><UiButton variant="secondary" :disabled="busy" @click="confirm('Request a new link and invalidate the prior invitation secret?',() => run(() => api.invitationAction(row.id,'resend'),'A new delivery request was recorded. Check its actual status.'))">Request new link</UiButton><UiButton variant="secondary" :disabled="busy" @click="confirm('Revoke this invitation?',() => run(() => api.invitationAction(row.id,'revoke'),'Invitation revoked.'))">Revoke</UiButton></template></div></td>
 </tr></tbody></table></div><p v-else class="admin-empty">No {{ kind }} match this view.</p><ListPagination :meta="meta" :loading="busy" @page="changePage" /></UiCard>
 </template><ConfirmDialog :open="!!confirmation" :message="confirmation?.message" :working="busy" @cancel="confirmation = null" @confirm="confirmation?.action()" />
 </div>
</template>
