<script setup>
import { onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import UiButton from './UiButton.vue';

const props = defineProps({
    pages: { type: Number, default: 1 },
    label: { type: String, default: 'Document preview' },
});

const page = ref(1);
const zoom = ref('fit');
const fitScale = ref(0.75);
const region = useTemplateRef('region');
const viewport = useTemplateRef('viewport');
const sheet = useTemplateRef('sheet');
let observer;

onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        const width = sheet.value?.offsetWidth;
        if (width && entry.contentRect.width) {
            fitScale.value = Math.min(1, entry.contentRect.width / width);
        }
    });
    observer.observe(viewport.value);
});

onBeforeUnmount(() => observer?.disconnect());
watch(() => props.pages, count => { page.value = Math.min(page.value, count); });
watch(page, () => viewport.value?.scrollTo(0, 0));

async function fullscreen() {
    try {
        if (document.fullscreenElement) await document.exitFullscreen();
        else await region.value?.requestFullscreen();
    } catch { /* Browser may disallow fullscreen. */ }
}
</script>

<template>
    <section ref="region" class="ui-document-preview" :aria-label="label">
        <div class="workforce-toolbar">
            <div class="admin-actions">
                <UiButton variant="icon" aria-label="Previous page" :disabled="page <= 1" @click="page--">
                    <AppIcon name="arrow" class="previous-page-icon" />
                </UiButton>
                <span aria-live="polite">{{ page }} / {{ pages }}</span>
                <UiButton variant="icon" aria-label="Next page" :disabled="page >= pages" @click="page++">
                    <AppIcon name="arrow" />
                </UiButton>
            </div>
            <div class="admin-actions">
                <select v-model="zoom" aria-label="Zoom">
                    <option value="fit">Fit width</option>
                    <option v-for="value in [50, 75, 100, 125]" :key="value" :value="value">{{ value }}%</option>
                </select>
                <UiButton variant="secondary" @click="fullscreen">Full screen</UiButton>
            </div>
        </div>
        <div ref="viewport" class="document-scroll" tabindex="0">
            <div ref="sheet" class="document-sheet" :style="{ zoom: zoom === 'fit' ? fitScale : zoom / 100 }">
                <slot :page="page" />
            </div>
        </div>
    </section>
</template>

