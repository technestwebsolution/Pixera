<script setup>
import LoadingIndicator from './LoadingIndicator.vue';
defineProps({ loading: Boolean, error: String });
</script>

<template>
    <p v-if="loading" role="status" class="ui-request-loading"><LoadingIndicator /> Loading…</p>
    <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
</template>
