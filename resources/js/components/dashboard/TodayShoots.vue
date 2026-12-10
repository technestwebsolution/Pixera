<script setup>
import UiCard from '../ui/UiCard.vue';
import AppIcon from '../ui/AppIcon.vue';
import LoadingIndicator from '../ui/LoadingIndicator.vue';
import UiButton from '../ui/UiButton.vue';
import UiSectionHeader from '../ui/UiSectionHeader.vue';

defineEmits(['navigate']);
defineProps({ shoots:Array, state: { type: String, default: 'unavailable' }, canView: Boolean, canCreate: Boolean });
</script>
<template>
    <UiCard class="studio-card studio-today-shoots">
        <UiSectionHeader title="Today's Shoots">
            <template #actions>
            <div class="studio-card-actions">
                <UiButton variant="outline" :disabled="!canView" @click="$emit('navigate','/events/calendar')"><AppIcon name="calendar"/>Calendar</UiButton>
                <UiButton :disabled="!canCreate" @click="$emit('navigate','/events?new=1')"><AppIcon name="plus"/>Add Shoot</UiButton>
            </div>
            </template>
        </UiSectionHeader>
        <div v-if="shoots" class="settings-list"><p v-if="!shoots.length">No scheduled shoots today.</p><article v-for="shoot in shoots" :key="shoot.id"><h3>{{shoot.title}}</h3><p>{{shoot.project_title}} · {{shoot.starts_at}} — {{shoot.ends_at}} · {{shoot.venue}}</p><UiButton variant="secondary" @click="$emit('navigate','/events/'+shoot.project_id+'/shoots')">Open Event</UiButton></article></div>
        <div v-else class="studio-shoots-state" :aria-busy="state==='loading'||undefined">
            <LoadingIndicator v-if="state==='loading'"/>
            <span v-else class="studio-empty-icon">
                <AppIcon name="calendar"/>
            </span>
            <h3>{{state==='loading'?'Loading your schedule…':'Your next story starts here'}}</h3>
            <p v-if="state==='error'" role="alert">Scheduling could not be loaded.</p>
            <p v-else-if="state!=='loading'">Events scheduling is unavailable for this workspace or your current permissions.</p>
            <span v-if="state==='unavailable'" class="studio-neutral-badge">Unavailable</span>
        </div>
    </UiCard>
</template>
