<script setup>
import UiCard from '../ui/UiCard.vue';
import AppIcon from '../ui/AppIcon.vue';
import LoadingIndicator from '../ui/LoadingIndicator.vue';
import UiButton from '../ui/UiButton.vue';
import UiSectionHeader from '../ui/UiSectionHeader.vue';

defineProps({ state: { type: String, default: 'unavailable' } });
</script>
<template>
    <UiCard class="studio-card studio-today-shoots">
        <UiSectionHeader title="Today's Shoots">
            <template #actions>
            <div class="studio-card-actions">
                <UiButton variant="outline" disabled title="Calendar — Coming Soon"><AppIcon name="calendar"/>Calendar</UiButton>
                <UiButton disabled title="Add Shoot — Coming Soon"><AppIcon name="plus"/>Add Shoot</UiButton>
            </div>
            </template>
        </UiSectionHeader>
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
