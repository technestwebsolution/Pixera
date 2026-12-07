<script setup>
defineProps({
    eyebrow: { type: String, default: '' },
    title: { type: String, required: true },
    description: { type: String, default: '' },
});
</script>

<template>
    <header class="studio-page-heading ui-page-header">
        <div class="ui-page-header-copy">
            <p v-if="eyebrow" class="studio-eyebrow">{{ eyebrow }}</p>
            <h1 class="ui-page-title">{{ title }}</h1>
            <p v-if="description" class="ui-page-description">{{ description }}</p>
        </div>
        <div v-if="$slots.actions" class="ui-page-header-actions"><slot name="actions" /></div>
    </header>
</template>
