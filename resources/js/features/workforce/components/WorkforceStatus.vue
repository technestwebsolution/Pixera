<script setup>
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
defineProps({ loading: Boolean, error: String });
</script>

<template>
    <p v-if="loading" role="status" class="workforce-loading"><LoadingIndicator /> Loading…</p>
    <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
</template>
