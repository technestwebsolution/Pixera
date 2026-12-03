<script setup>
import UiCard from '../../../components/ui/UiCard.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
defineProps({ preview: { type: Boolean, default: true }, roles: { type: Array, default: () => [] } });
</script>

<template><div class="dashboard-heading"><p class="eyebrow text-brand">A CLEARER PICTURE</p><h2>Room for your next chapter.</h2><p class="muted">Your studio overview will come together here.</p><p v-if="!preview && roles.length" class="role-badges">Your agency role: {{ roles.join(', ') }}</p></div><UiCard><EmptyState icon="camera" title="A fresh canvas for your studio" :description="preview ? 'Bookings, clients and creative work will appear here when their modules are connected. No studio data is available in this visual preview.' : 'Your studio is ready. Bookings, clients and creative work will appear here as their modules become available.'" /></UiCard><div class="overview-notes"><UiCard><span class="section-label">THOUGHTFULLY CONNECTED</span><h3>From first enquiry to final frame.</h3><p class="muted">A shared workspace for your team, without losing sight of the details.</p></UiCard><UiCard><span class="section-label">BUILT AROUND YOUR STUDIO</span><h3>A place for every part of your work.</h3><p class="muted">Planned tools are shown in the sidebar. They are not available yet.</p></UiCard></div></template>
