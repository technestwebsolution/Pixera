<script setup>
defineProps({ href: { type: String, required: true }, active: Boolean, disabled: Boolean });
const emit = defineEmits(['navigate']);
</script>

<template>
    <span v-if="disabled" aria-disabled="true"><slot /></span>
    <a v-else :href="href" :aria-current="active ? 'page' : undefined" @click.exact.prevent="emit('navigate', href)"><slot /></a>
</template>
