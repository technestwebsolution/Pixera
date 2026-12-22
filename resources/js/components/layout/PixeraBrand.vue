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
            width="1043"
            height="256"
        />
    </div>
</template>
