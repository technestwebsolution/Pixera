<script setup>
import AdministrationPage from '../../administration/pages/AdministrationPage.vue';
import UiCard from '../../../components/ui/UiCard.vue';
const props = defineProps({ api: Object, capabilities: Array, agency: Object });
const emit = defineEmits(['navigate']);
</script>

<template>
    <UiCard><h3>People</h3><div class="admin-actions">
        <a v-if="props.capabilities.includes('employees.invite')" href="/employees/invitations" @click.exact.prevent="emit('navigate', '/employees/invitations')">Invitations</a>
        <a v-if="props.capabilities.includes('roles.view')" href="/roles" @click.exact.prevent="emit('navigate', '/roles')">Roles and permissions</a>
    </div></UiCard>
    <AdministrationPage :api="api" :agency-scope="agency.id" people-summary page="/employees" :capabilities="capabilities" @navigate="emit('navigate', $event)" />
</template>
