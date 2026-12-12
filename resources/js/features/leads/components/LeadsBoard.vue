<script setup>
import UiButton from '../../../components/ui/UiButton.vue';
import LeadCard from './LeadCard.vue';
import { label, minorAmount } from '../format.js';
defineProps({ columns: Object, today: String, canChange: Boolean });
const emit = defineEmits(['open', 'stage', 'move', 'more']);
function drop(event, stage) {
    const id = event.dataTransfer.getData('text/plain');
    if (id) emit('move', id, stage);
}
</script>

<template>
    <div class="leads-board" role="region" aria-label="Lead pipeline" tabindex="0">
        <section v-for="(column, stage) in columns" :key="stage" class="lead-column" @dragover.prevent @drop.prevent="drop($event, stage)">
            <header class="workforce-toolbar"><h3>{{ label(stage) }}</h3><span>{{ column.total }}</span></header>
            <p v-for="(value, index) in column.values" :key="index">{{ minorAmount(value.total_minor, value.currency) }}</p>
            <p v-if="!column.data.length" class="workforce-muted">No leads in this stage.</p>
            <div v-for="lead in column.data" :key="lead.id" :draggable="canChange && !lead.archived_at" @dragstart="$event.dataTransfer.setData('text/plain', lead.id)">
                <LeadCard :lead="lead" :today="today" :can-change="canChange && !lead.archived_at" @open="emit('open', $event)" @stage="emit('stage', $event)" />
            </div>
            <UiButton v-if="column.current_page < column.last_page" variant="secondary" @click="emit('more', stage, column.current_page + 1)">Load more</UiButton>
        </section>
    </div>
</template>
