<script setup>
import { initials } from './personInitials.js';
defineProps({ name: { type: String, required: true } });
</script>

<template>
    <span class="ui-person"><span class="ui-person-avatar" aria-hidden="true">{{ initials(name) }}</span><span>{{ name }}</span></span>
</template>
