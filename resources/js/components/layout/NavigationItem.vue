<script setup>
import AppIcon from '../ui/AppIcon.vue';
defineProps({ label: { type: String, required: true }, icon: { type: String, default: 'grid' }, active: Boolean });
</script>

<template><button type="button" class="nav-item" :class="{ active }" :disabled="!active" :aria-current="active ? 'page' : undefined"><AppIcon :name="icon" /><span>{{ label }}</span><span v-if="!active" class="planned">Planned</span></button></template>
