<script setup>
import UiCard from '../ui/UiCard.vue';
import AppIcon from '../ui/AppIcon.vue';
import LoadingIndicator from '../ui/LoadingIndicator.vue';

defineProps({ state: { type: String, default: 'unavailable' } });
</script>
<template>
    <UiCard class="studio-card studio-today-shoots">
        <header class="studio-section-header">
            <h2>Today's Shoots</h2>
            <div class="studio-card-actions">
                <button type="button" class="studio-outline-button" disabled title="Calendar — Coming Soon"><AppIcon name="calendar"/>Calendar</button>
                <button type="button" class="studio-primary-button" disabled title="Add Shoot — Coming Soon"><AppIcon name="plus"/>Add Shoot</button>
            </div>
        </header>
        <div class="studio-shoots-state" :aria-busy="state==='loading'||undefined">
            <LoadingIndicator v-if="state==='loading'"/>
            <span v-else class="studio-empty-icon">
                <AppIcon name="calendar"/>
            </span>
            <h3>{{state==='loading'?'Loading your schedule…':'Your next story starts here'}}</h3>
            <p v-if="state==='error'" role="alert">Scheduling could not be loaded.</p>
            <p v-else-if="state!=='loading'">Shoot scheduling is not yet available.<br/>Your daily schedule will appear here when bookings are connected.</p>
            <span v-if="state==='unavailable'" class="studio-neutral-badge">Coming Soon</span>
        </div>
    </UiCard>
</template>
