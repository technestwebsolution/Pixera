<script setup>
import { ref } from 'vue';
import DashboardLayout from '../layouts/DashboardLayout.vue';
import DashboardPage from '../features/dashboard/pages/DashboardPage.vue';
import UiCard from '../components/ui/UiCard.vue';
import ComponentShowcase from './ComponentShowcase.vue';
const mode = new URLSearchParams(window.location.search).get('preview');
const state = ref('ready');
const stateMessage = ref('A single authorized studio opens automatically after sign-in.');
</script>

<template><ComponentShowcase v-if="mode === 'components'"/><div v-else-if="mode !== 'dashboard'" class="preview-banner"><strong>Development preview · Synthetic fixtures · No authentication or access granted</strong><div><a href="/">Sign-in page</a><a href="/?preview=dashboard">Dashboard shell</a><a href="/?preview=components">UI components</a></div></div><DashboardLayout v-if="mode === 'dashboard'" agency-name="Example Creative Studio (synthetic)" user-label="Preview user"><DashboardPage /></DashboardLayout><main v-else-if="mode !== 'components'" class="preview-stage"><UiCard><label class="preview-control">Preview state<select v-model="state"><option value="ready">Ready</option><option value="loading">Loading</option><option value="empty">Empty</option><option value="error">Error</option></select></label><p role="status" class="muted">{{ state === 'error' ? 'Synthetic studio activation error.' : stateMessage }}</p></UiCard></main></template>
