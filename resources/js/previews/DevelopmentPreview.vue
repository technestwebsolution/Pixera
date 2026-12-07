<script setup>
import { computed, ref } from 'vue';
import AgencySelector from '../components/auth/AgencySelector.vue';
import DashboardLayout from '../layouts/DashboardLayout.vue';
import DashboardPage from '../features/dashboard/pages/DashboardPage.vue';
import UiCard from '../components/ui/UiCard.vue';
import ComponentShowcase from './ComponentShowcase.vue';
const mode = new URLSearchParams(window.location.search).get('preview');
const state = ref('ready');
const selected = ref('');
const fixtures = [{ id: 'synthetic-one', name: 'Example Creative Studio', membership: 'Synthetic Agency Admin membership' }, { id: 'synthetic-two', name: 'Example Portrait Studio', membership: 'Synthetic Photographer membership' }];
const agencies = computed(() => state.value === 'empty' ? [] : fixtures);
</script>

<template><ComponentShowcase v-if="mode === 'components'"/><div v-else-if="mode !== 'dashboard'" class="preview-banner"><strong>Development preview · Synthetic fixtures · No authentication or access granted</strong><div><a href="/">Sign-in page</a><a href="/?preview=agency">Agency selector</a><a href="/?preview=dashboard">Dashboard shell</a><a href="/?preview=components">UI components</a></div></div><DashboardLayout v-if="mode === 'dashboard'" agency-name="Example Creative Studio (synthetic)" user-label="Preview user"><DashboardPage /></DashboardLayout><main v-else-if="mode !== 'components'" class="preview-stage"><UiCard><label class="preview-control">Preview state<select v-model="state"><option value="ready">Ready</option><option value="loading">Loading</option><option value="empty">Empty</option><option value="error">Error</option></select></label><AgencySelector :agencies="agencies" :loading="state === 'loading'" :error="state === 'error' ? 'Synthetic loading error. Please try again.' : ''" @continue="selected = 'Preview selection only. No membership or access has been granted.'" /><p role="status" class="muted">{{ selected }}</p></UiCard></main></template>
