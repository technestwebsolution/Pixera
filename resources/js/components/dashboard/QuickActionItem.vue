<script setup>
import AppIcon from '../ui/AppIcon.vue';

defineProps({ action: Object, working: Boolean });
defineEmits(['navigate']);
</script>
<template>
    <button
        type="button"
        class="studio-quick-action"
        :disabled="!action.available||working"
        :title="!action.available?'Unavailable until implemented and authorized':undefined"
        @click="$emit('navigate',action.path)"
    >
        <span>
            <AppIcon :name="action.icon"/>
        </span>
        <strong>{{action.label}}</strong>
        <small v-if="!action.path">Coming Soon</small>
        <small v-else-if="!action.available">Not available</small>
        <AppIcon v-else name="arrow"/>
    </button>
</template>
