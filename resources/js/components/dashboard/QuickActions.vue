<script setup>
import { computed } from 'vue';
import UiCard from '../ui/UiCard.vue';
import QuickActionItem from './QuickActionItem.vue';
import { quickActions } from '../../features/dashboard/dashboardPresentation.js';

const props = defineProps({
    capabilities: { type: Array, default: () => [] },
    working: Boolean,
});
defineEmits(['navigate']);
const actions = computed(() => quickActions(props.capabilities));
</script>
<template>
    <UiCard class="studio-card studio-quick-actions">
        <header class="studio-section-header">
            <div>
                <h2>Quick Actions</h2>
                <p>Less searching. More creating.</p>
            </div>
        </header>
        <div class="studio-quick-grid">
            <QuickActionItem
                v-for="action in actions"
                :key="action.label"
                :action="action"
                :working="working"
                @navigate="$emit('navigate',$event)"
            />
        </div>
        <p v-if="capabilities.includes('employees.invite')" class="studio-section-note">Manage invitations and view their delivery status. Invited members must activate their accounts before signing in.</p>
    </UiCard>
</template>
