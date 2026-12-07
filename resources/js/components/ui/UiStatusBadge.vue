<script setup>
defineProps({
    tone: { type: String, default: 'neutral', validator: value => ['neutral', 'success', 'warning', 'error'].includes(value) },
});
</script>

<template>
    <span class="ui-status-badge" :data-tone="tone"><slot /></span>
</template>
