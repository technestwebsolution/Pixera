<script setup>
import pixeraLogo from '../../../images/pixera-logo-horizontal.png';

defineProps({ light: Boolean });
</script>

<template>
    <div class="brand" :class="{ 'brand-light': light }">
        <img
            :src="pixeraLogo"
            alt="Pixera — Your stories. In focus."
            class="brand-logo"
            width="600"
            height="200"
        />
    </div>
</template>
