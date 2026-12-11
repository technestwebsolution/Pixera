import { computed, onBeforeUnmount, ref } from 'vue';

const maxEntries = 30;
const maxTransfers = 2;
const active = ['preparing', 'uploading', 'saving', 'processing'];
const statuses = ['ready', 'failed', 'cancelled', 'preview_unavailable'];

export function validateDrivePhoto(file, limits) {
    if (!file.size || file.size > limits.max_bytes) return 'This file is empty or above the upload size limit.';
    if (!limits.mime_types.includes(file.type)) return 'This image format is unsupported.';
    return '';
}

export function useDriveUploads({ currentDestination, limits, galleryApi, onRegistered }) {
    const entries = ref([]);
    const selectionError = ref('');
    const completed = computed(() => entries.value.filter(item => item.status === 'ready').length);
    const failed = computed(() => entries.value.filter(item => ['failed', 'preview_unavailable'].includes(item.status)).length);
    let running = 0;

    function assertDestination(item, signal) {
        signal.throwIfAborted();
        const current = currentDestination();
        if (!current || current.key !== item.destination.key) throw new DOMException('Gallery storage changed', 'AbortError');
        item.destination.api.assertContext(item.destination.context, signal);
    }

    function addFiles(files) {
        const destination = currentDestination();
        if (!destination || !limits.value) return;
        const remaining = maxEntries - entries.value.length;
        selectionError.value = files.length > remaining ? 'The queue holds 30 files. Clear finished entries to add more.' : '';
        for (const file of Array.from(files).slice(0, remaining)) {
            const error = validateDrivePhoto(file, limits.value);
            entries.value.push({
                id: crypto.randomUUID(), file, destination, error, validationError: Boolean(error),
                status: error ? 'failed' : 'waiting', progress: 0, controller: null, asset: null,
                previewUrl: error ? '' : URL.createObjectURL(file),
            });
        }
        pump();
    }

    function pump() {
        while (running < maxTransfers) {
            const item = entries.value.find(entry => entry.status === 'waiting');
            if (!item) return;
            running++;
            void upload(item).finally(() => {
                running--;
                pump();
            });
        }
    }

    async function upload(item) {
        const controller = new AbortController();
        item.controller = controller;
        item.status = 'preparing';
        const { signal } = controller;
        const { api, context, galleryId, folderId, connectionGeneration, galleryGeneration } = item.destination;
        try {
            assertDestination(item, signal);
            if (!item.asset) {
                const bytes = await item.file.arrayBuffer();
                assertDestination(item, signal);
                const digest = await crypto.subtle.digest('SHA-256', bytes);
                assertDestination(item, signal);
                const checksum = Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
                const { data: intent } = await api.createUploadIntent(galleryId, {
                    idempotency_key: item.id, original_filename: item.file.name, mime_type: item.file.type,
                    expected_byte_size: item.file.size, expected_checksum: checksum,
                    linked_folder_id: folderId, connection_generation: connectionGeneration, gallery_generation: galleryGeneration,
                }, { signal, context });
                assertDestination(item, signal);
                item.status = 'uploading';
                const { data } = await api.uploadFile(galleryId, intent.upload_intent_id, item.file, {
                    signal, context, galleryGeneration,
                    onProgress(loaded, total) {
                        if (signal.aborted) return;
                        item.progress = total > 0 ? Math.round((loaded / total) * 100) : 0;
                        if (loaded >= total) item.status = 'saving';
                    },
                });
                assertDestination(item, signal);
                item.asset = data;
                item.progress = 100;
                onRegistered();
            }

            item.status = 'processing';
            const path = '/api/v1/galleries/' + encodeURIComponent(galleryId) + '/assets/' + encodeURIComponent(item.asset.asset_id)
                + '/thumbnail?version=' + item.asset.current_version + '&variant=thumb_sm';
            const url = await galleryApi().fetchThumbnailBlobUrl(path, { signal });
            URL.revokeObjectURL(url);
            assertDestination(item, signal);
            item.status = 'ready';
        } catch (failure) {
            const cancelled = signal.aborted || failure?.name === 'AbortError' || failure?.code === 'studio_changed';
            item.status = cancelled ? 'cancelled' : item.asset ? 'preview_unavailable' : 'failed';
            item.error = cancelled
                ? 'Transfer stopped. Retry checks for an upload Drive may already have received.'
                : (item.asset ? 'Photo saved. Its preview is unavailable. Retry the preview.' : failure?.message || 'Upload could not be completed.');
        } finally {
            item.controller = null;
        }
    }

    function cancel(item) {
        if (item.controller) item.controller.abort();
        else if (item.status === 'waiting') item.status = 'cancelled';
    }

    function retry(item) {
        if (item.controller || item.validationError || currentDestination()?.key !== item.destination.key) return;
        item.status = 'waiting';
        item.error = '';
        item.progress = 0;
        pump();
    }

    function remove(items) {
        for (const item of items) {
            if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
        }
        entries.value = entries.value.filter(item => !items.includes(item));
    }

    function reset() {
        for (const item of entries.value) cancel(item);
        remove(entries.value);
        selectionError.value = '';
    }

    onBeforeUnmount(reset);

    return {
        entries, completed, failed, selectionError, addFiles, retry, cancel, reset,
        isActive: item => active.includes(item.status) || item.status === 'waiting',
        clearFinished: () => remove(entries.value.filter(item => statuses.includes(item.status) && !item.controller)),
    };
}
