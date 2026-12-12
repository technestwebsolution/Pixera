<script setup>
defineProps({
    eyebrow: { type: String, default: '' },
    title: { type: String, required: true },
    description: { type: String, default: '' },
    headingId: { type: String, default: '' },
    level: { type: String, default: 'h2', validator: value => ['h2', 'h3'].includes(value) },
});
</script>

<template>
    <header class="studio-section-header">
        <div>
            <p v-if="eyebrow" class="studio-eyebrow">{{ eyebrow }}</p>
            <h2 v-if="level === 'h2'" :id="headingId || undefined">{{ title }}</h2>
            <h3 v-else :id="headingId || undefined">{{ title }}</h3>
            <p v-if="description">{{ description }}</p>
        </div>
        <div v-if="$slots.actions" class="ui-section-header-actions"><slot name="actions" /></div>
    </header>
</template>
