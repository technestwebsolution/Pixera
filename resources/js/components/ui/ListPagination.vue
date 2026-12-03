<script setup>
import UiButton from './UiButton.vue';
defineProps({ meta: Object, loading: Boolean });
defineEmits(['page']);
</script>
<template><div v-if="meta" class="admin-pagination"><span>{{ meta.total }} records · Page {{ meta.current_page }} of {{ meta.last_page }}</span><div class="admin-actions"><UiButton variant="secondary" :disabled="loading || meta.current_page <= 1" @click="$emit('page', meta.current_page - 1)">Previous</UiButton><UiButton variant="secondary" :disabled="loading || meta.current_page >= meta.last_page" @click="$emit('page', meta.current_page + 1)">Next</UiButton></div></div></template>
