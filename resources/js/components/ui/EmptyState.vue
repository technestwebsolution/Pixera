<script setup>
import AppIcon from './AppIcon.vue';
defineProps({ title: { type: String, required: true }, description: { type: String, required: true }, icon: { type: String, default: 'folder' } });
</script>

<template><div class="empty-state"><span class="empty-icon"><AppIcon :name="icon" /></span><h2>{{ title }}</h2><p>{{ description }}</p><slot /></div></template>
