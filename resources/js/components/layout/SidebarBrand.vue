<script setup>
import pixeraLogo from '../../../images/pixera-logo-horizontal.png';

defineProps({ collapsed: Boolean });
</script>

<template>
    <div class="studio-brand" :class="{ 'studio-brand-mark': collapsed }">
        <img :src="pixeraLogo" alt="Pixera" width="1043" height="256" />
    </div>
</template>
