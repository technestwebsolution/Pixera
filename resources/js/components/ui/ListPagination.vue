<script setup>
import UiButton from './UiButton.vue';
defineProps({ meta: Object, loading: Boolean });
defineEmits(['page']);
</script>
<template>
    <div v-if="meta && (meta.total > 0 || meta.last_page > 1 || meta.current_page > 1)" class="admin-pagination">
        <span>
            <template v-if="meta.total != null">{{ meta.total }} {{ meta.total === 1 ? 'record' : 'records' }}</template>
            <template v-if="meta.last_page > 1">{{ meta.total != null ? ' · ' : '' }}Page {{ meta.current_page }} of {{ meta.last_page }}</template>
        </span>
        <div v-if="meta.last_page > 1 || meta.current_page > 1" class="admin-actions">
            <UiButton variant="secondary" :disabled="loading || meta.current_page <= 1" @click="$emit('page', meta.current_page - 1)">Previous</UiButton>
            <UiButton variant="secondary" :disabled="loading || meta.current_page >= meta.last_page" @click="$emit('page', meta.current_page + 1)">Next</UiButton>
        </div>
    </div>
</template>
