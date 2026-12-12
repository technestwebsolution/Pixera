<script setup>
import { onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import UiImageUpload from '../../../components/ui/UiImageUpload.vue';
import { loadLocalPreview, renderWatermarkPreview } from '../watermarkPreview.js';
const props = defineProps({ preferences: Object, logoUrl: String });
const canvas = ref(null);
const image = shallowRef(null);
const error = ref('');
let generation = 0;
let redraw = 0;
async function pick(file) {
    const ticket = ++generation;
    try { const selected = await loadLocalPreview(file); if (ticket === generation) { error.value = ''; image.value = selected; } }
    catch (failure) { if (ticket === generation) error.value = failure.message; }
}
async function draw() {
    if (!image.value || !canvas.value || !props.preferences.mode) return;
    const ticket = ++redraw;
    try {
        let logo = null;
        if (props.preferences.mode === 'logo' && props.logoUrl) {
            const url = new URL(props.logoUrl, window.location.origin);
            if (url.origin !== window.location.origin) throw new Error('Studio logo is unavailable.');
            logo = new Image();
            logo.src = url.href;
            await logo.decode();
        }
        if (ticket !== redraw) return;
        renderWatermarkPreview(canvas.value, image.value, props.preferences, logo);
        error.value = '';
    } catch (failure) {
        if (ticket === redraw) { canvas.value?.getContext('2d')?.clearRect(0, 0, canvas.value.width, canvas.value.height); error.value = failure.message; }
    }
}
watch([image, () => props.preferences], draw, { deep: true, flush: 'post' });
onBeforeUnmount(() => { generation++; redraw++; });
</script>

<template>
    <section class="settings-form">
        <h3>Local preview</h3><p>The preview image stays on this device.</p>
        <UiImageUpload :limit="20" label="Choose preview image" @file="pick" />
        <p v-if="error" role="alert">{{ error }}</p>
        <canvas v-if="image" ref="canvas" class="settings-preview" aria-label="Watermark preview" />
    </section>
</template>
