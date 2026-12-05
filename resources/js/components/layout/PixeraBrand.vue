<script setup>
import AppIcon from '../ui/AppIcon.vue';
defineProps({ light: Boolean });
</script>

<template>
    <div class="brand" :class="{ 'brand-light': light }" aria-label="Pixera">
        <span class="brand-symbol"><AppIcon name="camera" /></span><span>pixera<span class="brand-dot">.</span></span>
    </div>
</template>
