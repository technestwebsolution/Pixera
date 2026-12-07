<script setup>
defineProps({ label: { type: String, required: true }, calendar: Boolean });
</script>

<template>
    <div class="ui-table-scroll" role="region" tabindex="0" :aria-label="label">
        <table class="ui-data-table" :class="{ 'ui-data-calendar': calendar }"><slot /></table>
    </div>
</template>
