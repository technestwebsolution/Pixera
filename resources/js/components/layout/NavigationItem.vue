<script setup>
import AppIcon from '../ui/AppIcon.vue';
defineProps({ label: { type: String, required: true }, icon: { type: String, default: 'grid' }, active: Boolean, available: Boolean });
</script>
<template><button type="button" class="nav-item" :class="{ active }" :disabled="!available" :aria-current="active ? 'page' : undefined"><AppIcon :name="icon" /><span>{{ label }}</span><span v-if="!available" class="planned">Planned</span></button></template>
