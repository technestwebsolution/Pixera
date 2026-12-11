<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import UiButton from '../../../components/ui/UiButton.vue';

const props = defineProps({
    open: Boolean, disabled: Boolean, limits: Object, entries: { type: Array, default: () => [] },
    completed: Number, failed: Number, activeCount: Number, selectionError: String, isActive: Function,
});
const emit = defineEmits(['close', 'files', 'cancel', 'retry', 'clear']);
const labels = {
    waiting: 'Waiting', preparing: 'Preparing', uploading: 'Uploading to Pixera', saving: 'Saving to Google Drive',
    processing: 'Processing thumbnail', ready: 'Ready', failed: 'Failed', cancelled: 'Cancelled',
    preview_unavailable: 'Preview unavailable',
};
const dialog = ref(null);
const fileInput = ref(null);
const guide = computed(() => props.limits
    ? props.limits.mime_types.map(type => type.split('/').at(-1).toUpperCase()).join(', ')
        + ' up to ' + Number((props.limits.max_bytes / 1048576).toFixed(1)) + ' MiB each.'
    : '');

function selectFiles(event) {
    emit('files', event.target.files);
    event.target.value = '';
}

watch(() => props.open, async open => {
    await nextTick();
    if (open !== props.open || !dialog.value) return;
    if (open && !dialog.value.open) dialog.value.showModal();
    if (!open && dialog.value.open) dialog.value.close();
});

onBeforeUnmount(() => dialog.value?.close());
</script>

<template>
    <dialog ref="dialog" class="pixera-modal pixera-modal-wide gallery-drive-dialog" aria-labelledby="drive-upload-title" @cancel.prevent="emit('close')">
        <header class="pixera-modal-head">
            <h2 id="drive-upload-title">Upload photos</h2>
            <UiButton variant="ghost" class="gallery-icon-button" :aria-label="activeCount ? 'Minimize uploads' : 'Close uploads'" @click="emit('close')">
                <AppIcon :name="activeCount ? 'minus' : 'close'" />
            </UiButton>
        </header>
        <div v-if="limits" class="gallery-upload-dropzone" @dragover.prevent @drop.prevent="emit('files', $event.dataTransfer?.files)">
            <AppIcon name="upload" />
            <strong>Drop photographs here</strong>
            <p>{{ guide }}</p>
            <input ref="fileInput" type="file" hidden multiple :accept="limits.mime_types.join(',')" @change="selectFiles">
            <UiButton :disabled="disabled" @click="fileInput.click()">Browse files</UiButton>
        </div>
        <p v-if="selectionError" class="error-callout" role="alert">{{ selectionError }}</p>
        <div v-if="entries.length" class="gallery-upload-queue" aria-label="Drive photo upload queue">
            <div class="gallery-toolbar">
                <p class="gallery-meta-line" role="status">{{ completed }} ready · {{ failed }} need attention<span v-if="activeCount"> · {{ activeCount }} in queue</span></p>
                <UiButton variant="ghost" @click="emit('clear')">Clear finished</UiButton>
            </div>
            <ul class="gallery-grant-list">
                <li v-for="item in entries" :key="item.id" class="gallery-upload-row">
                    <img v-if="item.previewUrl" :src="item.previewUrl" alt="" class="gallery-workspace-thumb">
                    <div class="gallery-upload-detail">
                        <strong>{{ item.file.name }}</strong>
                        <p class="gallery-meta-line">{{ labels[item.status] }}<span v-if="item.error"> · {{ item.error }}</span></p>
                        <progress v-if="isActive(item) || item.status === 'ready'" :value="item.progress" max="100"
                            :aria-label="'Upload progress for ' + item.file.name" />
                    </div>
                    <UiButton v-if="isActive(item)" variant="secondary" @click="emit('cancel', item)">Cancel</UiButton>
                    <UiButton v-else-if="!item.validationError && item.status !== 'ready'" variant="secondary" :disabled="disabled"
                        @click="emit('retry', item)">Retry</UiButton>
                </li>
            </ul>
        </div>
    </dialog>
</template>
