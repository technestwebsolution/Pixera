<script setup>
import { ref } from 'vue';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import TextInput from '../components/ui/TextInput.vue';
import UiButton from '../components/ui/UiButton.vue';
import UiCard from '../components/ui/UiCard.vue';
import UiDataTable from '../components/ui/UiDataTable.vue';
import UiDrawer from '../components/ui/UiDrawer.vue';
import UiFileUpload from '../components/ui/UiFileUpload.vue';
import UiPageHeader from '../components/ui/UiPageHeader.vue';
import UiPerson from '../components/ui/UiPerson.vue';
import UiRequestState from '../components/ui/UiRequestState.vue';
import UiSectionHeader from '../components/ui/UiSectionHeader.vue';
import UiSelect from '../components/ui/UiSelect.vue';
import UiStatusBadge from '../components/ui/UiStatusBadge.vue';
import UiTextarea from '../components/ui/UiTextarea.vue';

const text = ref('Studio name');
const selection = ref('standard');
const note = ref('');
const drawerOpen = ref(false);
const confirmOpen = ref(false);
const selectedFile = ref('');
</script>

<template>
    <main class="component-showcase">
        <nav class="preview-banner" aria-label="Development preview navigation">
            <strong>Development preview · Synthetic interface values · No requests or records</strong>
            <div><a href="/?preview=agency">Agency selector</a><a href="/?preview=dashboard">Dashboard shell</a><a href="/">Sign-in page</a></div>
        </nav>
        <div class="component-showcase-content">
            <UiPageHeader eyebrow="PIXERA UI LIBRARY" title="Shared component showcase" description="Development-only examples rendered from the same reusable Vue components used in Pixera." />
            <UiCard>
                <UiSectionHeader title="Buttons" description="Variants, loading and disabled states." />
                <div class="component-showcase-row">
                    <UiButton>Primary</UiButton><UiButton variant="secondary">Secondary</UiButton>
                    <UiButton variant="outline">Outline</UiButton><UiButton variant="ghost">Ghost</UiButton>
                    <UiButton variant="destructive">Destructive</UiButton><UiButton :loading="true">Loading</UiButton>
                    <UiButton disabled>Disabled</UiButton><UiButton variant="icon" aria-label="Close showcase">×</UiButton>
                </div>
            </UiCard>
            <UiCard>
                <UiSectionHeader title="Form fields" description="Labels, v-model, helper values and validation feedback." />
                <div class="component-showcase-grid">
                    <TextInput id="showcase-name" v-model="text" label="Studio name" autocomplete="organization" />
                    <UiSelect id="showcase-plan" v-model="selection" label="Display density"><option value="standard">Standard</option><option value="compact">Compact</option></UiSelect>
                    <UiTextarea id="showcase-note" v-model="note" label="Internal note" rows="3" placeholder="Optional text" />
                    <UiFileUpload label="Choose a local PDF" accept="application/pdf" @select="selectedFile = $event?.name || ''" />
                </div>
                <p v-if="selectedFile" role="status">Selected file: {{ selectedFile }}</p>
            </UiCard>
            <UiCard>
                <UiSectionHeader title="Data and states" description="Shared status, people, table, request and empty-state patterns." />
                <div class="component-showcase-row"><UiPerson name="Sample studio member" /><UiStatusBadge>Draft</UiStatusBadge><UiStatusBadge tone="success">Saved</UiStatusBadge><UiStatusBadge tone="warning">Pending</UiStatusBadge><UiStatusBadge tone="error">Needs attention</UiStatusBadge></div>
                <UiRequestState :loading="true" />
                <UiDataTable label="Synthetic component examples">
                    <thead><tr><th scope="col">Component</th><th scope="col">Example</th><th scope="col">State</th></tr></thead>
                    <tbody><tr><th scope="row">UiButton</th><td>Action control</td><td>Enabled</td></tr><tr><th scope="row">UiInput</th><td>Field with label</td><td>Editable</td></tr></tbody>
                </UiDataTable>
                <EmptyState title="No preview data" description="This showcase has no connection to agency or platform records." icon="folder" />
            </UiCard>
            <UiCard>
                <UiSectionHeader title="Dialogs and drawers" description="Native accessible dialog components with close and confirmation events." />
                <div class="component-showcase-row"><UiButton variant="secondary" @click="drawerOpen = true">Open drawer</UiButton><UiButton variant="secondary" @click="confirmOpen = true">Open confirmation</UiButton></div>
            </UiCard>
        </div>
        <UiDrawer :open="drawerOpen" title="Example drawer" @close="drawerOpen = false">
            <p>This contains only synthetic presentation examples.</p>
            <template #footer><UiButton variant="secondary" @click="drawerOpen = false">Close</UiButton></template>
        </UiDrawer>
        <ConfirmDialog :open="confirmOpen" message="This development example does not save or change data." @cancel="confirmOpen = false" @confirm="confirmOpen = false" />
    </main>
</template>
