<script setup>
import { watch, onBeforeUnmount } from 'vue';
import { initials } from './studioNavigation.js';
import { useAgencyLogo } from '../../composables/useAgencyLogo.js';

const props = defineProps({
    agencyId: String,
    name: { type: String, default: 'No studio selected' },
    role: String,
    logoUrl: String,
    collapsed: Boolean,
});
const logo = useAgencyLogo();

watch(
    () => [props.agencyId, props.logoUrl],
    () => logo.load(props.agencyId, props.logoUrl),
    { immediate: true },
);
onBeforeUnmount(logo.dispose);
</script>
<template>
    <div class="studio-brand" :title="collapsed?name:undefined">
        <span class="studio-brand-avatar" :aria-busy="logo.loading.value||undefined">
            <img v-if="logo.src.value" :src="logo.src.value" :alt="name+' logo'" @error="logo.clear"/>
            <span v-else aria-hidden="true">{{initials(name)}}</span>
        </span>
        <div v-if="!collapsed" class="studio-brand-copy">
            <strong :title="name">{{name}}</strong>
            <span :title="role">{{role||'Agency member'}}</span>
        </div>
        <span v-else class="sr-only">{{name}} · {{role||'Agency member'}}</span>
    </div>
</template>
