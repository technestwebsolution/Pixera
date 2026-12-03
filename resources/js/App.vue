<script setup>
import { defineAsyncComponent } from 'vue';
import LoginPage from './features/auth/pages/LoginPage.vue';

const preview = import.meta.env.DEV && new URLSearchParams(window.location.search).has('preview');
const DevelopmentPreview = import.meta.env.DEV
    ? defineAsyncComponent(() => import('./previews/DevelopmentPreview.vue'))
    : null;
</script>

<template>
    <DevelopmentPreview v-if="preview" />
    <LoginPage v-else />
</template>
