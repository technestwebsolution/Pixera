<script setup>
import UiDataTable from '../../../components/ui/UiDataTable.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiPerson from '../../../components/ui/UiPerson.vue';
import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';
defineProps({rows:Array,capabilities:Array});defineEmits(['open','edit','lifecycle']);
</script>
<template><UiDataTable label="Client directory"><thead><tr><th>Client</th><th>Phone</th><th>Email</th><th>City</th><th>Added on</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<tr v-for="row in rows" :key="row.id"><th scope="row"><UiButton variant="ghost" class="lead-title" @click="$emit('open',row)"><UiPerson :name="row.name" /></UiButton></th><td>{{row.phone||'—'}}</td><td>{{row.email||'—'}}</td><td>{{row.city||'—'}}</td><td>{{row.created_at?.slice(0,10)}}</td><td><UiStatusBadge>{{row.archived_at?'Archived':'Active'}}</UiStatusBadge></td><td><details><summary>Actions</summary><div class="admin-actions"><UiButton variant="secondary" @click="$emit('open',row)">View client</UiButton><UiButton v-if="!row.archived_at&&capabilities.includes('clients.update')" variant="secondary" @click="$emit('edit',row)">Edit</UiButton><UiButton v-if="capabilities.includes('clients.'+(row.archived_at?'restore':'archive'))" variant="secondary" @click="$emit('lifecycle',row)">{{row.archived_at?'Restore':'Archive'}}</UiButton></div></details></td></tr>
</tbody></UiDataTable></template>
