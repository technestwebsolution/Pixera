<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import EmptyState from '../../components/ui/EmptyState.vue';
import ListPagination from '../../components/ui/ListPagination.vue';
import TextInput from '../../components/ui/TextInput.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiDrawer from '../../components/ui/UiDrawer.vue';
import UiRequestState from '../../components/ui/UiRequestState.vue';
import ClientForm from './components/ClientForm.vue';
import { useClientsWorkspace } from './composables/useClientsWorkspace.js';

const Directory = defineAsyncComponent(() => import('./components/ClientDirectory.vue'));
const Profile = defineAsyncComponent(() => import('./components/ClientProfile.vue'));
const props = defineProps({ api: Object, page: String, agency: Object, capabilities: { type: Array, default: () => [] } });
const emit = defineEmits(['navigate', 'dirty']);
const {
    list, summary, client, related, loading, saving, error, fields, drawer, editing, matches, pending,
    notice, action, search, id, section, url, can, navigate, load, openForm, closeForm, changed, save, lifecycle,
} = useClientsWorkspace(props, emit);
const leadSelected = ref(false);
const archived = computed(() => url.value.searchParams.get('status') === 'archived');
watch(drawer, () => { leadSelected.value = false; });
function open(row) {
    emit('navigate', '/clients/' + row.id);
}
</script>

<template>
    <section class="clients-workspace">
        <div v-if="!id" class="workforce-toolbar">
            <p>Manage your client relationships.</p>
            <UiButton v-if="can('create')" @click="openForm()">New client</UiButton>
        </div>
        <p v-if="notice" class="success-callout" role="status">{{ notice }}</p>
        <UiRequestState :loading="loading" :error="drawer ? '' : error" />
        <UiButton v-if="error && !drawer" variant="secondary" @click="load">Retry</UiButton>
        <template v-if="!id">
            <div v-if="summary" class="client-summary">
                <UiCard v-for="key in ['total', 'active', 'archived']" :key="key">
                    <p>{{ key }} clients</p><strong>{{ summary[key] }}</strong>
                </UiCard>
            </div>
            <UiCard>
                <div class="client-filters">
                    <TextInput id="clients-search" label="Search clients" type="search" placeholder="Name, phone, email or city"
                        v-model="search" maxlength="160" />
                    <UiButton variant="secondary" @click="navigate({ status: archived ? 'active' : 'archived', page: 1 })">
                        {{ archived ? 'Show active clients' : 'View archived clients' }}
                    </UiButton>
                </div>
            </UiCard>
            <UiCard v-if="list && !loading && (!error || drawer)">
                <template v-if="!list.data.length">
                    <EmptyState :title="summary?.total ? 'No matching clients' : 'No clients yet'" icon="people"
                        :description="summary?.total ? 'Try another search or switch between active and archived clients.' : 'Convert a lead to add your first client.'" />
                    <UiButton v-if="summary?.total" variant="secondary" @click="navigate({ search: null, status: null, page: 1 })">
                        Clear filters
                    </UiButton>
                </template>
                <Directory v-else :rows="list.data" :capabilities="capabilities" @open="open" @edit="openForm" @lifecycle="action = $event" />
                <ListPagination :meta="list" :loading="loading" @page="navigate({ page: $event })" />
            </UiCard>
        </template>
        <Profile v-else-if="client && !loading && (!error || drawer)" :api="api" :agency="agency" :client="client"
            :section="section" :related="related" :capabilities="capabilities" @navigate="emit('navigate', $event)"
            @section="navigate({ section: $event, page: 1 })" @edit="openForm" @lifecycle="action = $event" @page="navigate({ page: $event })" />
        <UiDrawer class="client-drawer" :open="drawer" :title="editing ? 'Edit client' : 'New client'" :busy="saving" @close="closeForm">
            <UiRequestState :error="error" />
            <p v-if="fields.duplicate_reviewed" class="field-error">{{ fields.duplicate_reviewed[0] }}</p>
            <template v-if="matches">
                <p role="alert">Matching clients exist. Review them before saving a separate record.</p>
                <ul>
                    <li v-for="row in matches" :key="row.id">
                        <UiButton variant="secondary" @click="open(row)">{{ row.name }} · {{ row.archived_at ? 'Archived' : 'Active' }}</UiButton>
                    </li>
                </ul>
                <UiButton :loading="saving" @click="save(pending, true)">Confirm separate client</UiButton>
            </template>
            <ClientForm v-if="drawer" :key="editing?.id || 'new'" :api="api" :agency="agency.id" :initial="editing"
                :fields="fields" :busy="saving" @ready="leadSelected = $event" @submit="save" @dirty="changed">
                <template #empty>
                    <UiButton variant="outline" @click="emit('navigate', '/leads')">Go to Leads</UiButton>
                </template>
            </ClientForm>
            <template #footer>
                <UiButton variant="secondary" :disabled="saving" @click="closeForm">Cancel</UiButton>
                <UiButton form="client-form" type="submit" :loading="saving" :disabled="!!matches || (!editing && !leadSelected)">
                    {{ editing ? 'Save client' : 'Convert to client' }}
                </UiButton>
            </template>
        </UiDrawer>
        <ConfirmDialog :open="!!action" :message="'Confirm ' + (action?.archived_at ? 'restore' : 'archive') + ' for ' + action?.name + '?'"
            :working="saving" @confirm="lifecycle" @cancel="!saving && (action = null)" />
    </section>
</template>
