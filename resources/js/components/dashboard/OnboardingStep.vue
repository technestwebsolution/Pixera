<script setup>
import AppIcon from '../ui/AppIcon.vue';
import UiButton from '../ui/UiButton.vue';

defineProps({ step: Object, index: Number });
defineEmits(['action']);
</script>
<template>
    <li class="studio-onboarding-step" :class="{'is-completed':step.state==='completed'}">
        <span class="studio-step-number" aria-hidden="true">
            <AppIcon v-if="step.state==='completed'" name="check"/>
            <span v-else>{{index+1}}</span>
        </span>
        <div class="studio-step-content">
            <h3>{{step.title}}</h3>
            <p>{{step.description}}</p>
            <span v-if="step.state==='completed'" class="studio-step-status"><AppIcon name="check"/>Completed</span>
            <UiButton v-else-if="step.action" variant="ghost" class="studio-step-action" :disabled="step.state!=='available'" @click="$emit('action',step.key)">{{step.action}}<AppIcon name="arrow"/></UiButton>
            <span v-if="step.state==='unavailable'" class="studio-step-unavailable">{{step.unavailableLabel || 'Coming Soon'}}</span>
        </div>
    </li>
</template>
