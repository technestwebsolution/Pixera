<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { dashboardGreeting } from '../../features/dashboard/dashboardPresentation.js';

const props = defineProps({
    name: String,
    timezone: { type: String, default: 'UTC' },
    setupProgress: { type: Number, default: null },
});
const now = ref(new Date());
const presentation = computed(() => dashboardGreeting(props.name, props.timezone, now.value));
let timer;

onMounted(() => {
    timer = window.setInterval(() => { now.value = new Date(); }, 60000);
});
onBeforeUnmount(() => window.clearInterval(timer));
</script>
<template>
    <header class="studio-greeting">
        <span v-if="setupProgress!==null" class="studio-header-progress">Studio setup {{setupProgress}}%</span>
        <p class="studio-eyebrow">
            <time :datetime="now.toISOString()" :title="presentation.timezone">{{presentation.date}}</time>
        </p>
        <h1>{{presentation.greeting}}<span class="studio-greeting-dot">.</span></h1>
        <p>Your studio, at a glance. Make room for your next great story.</p>
    </header>
</template>
