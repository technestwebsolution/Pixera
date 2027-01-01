<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import { requiresFolderChangeConfirmation } from '../drivePresentation.js';

const props = defineProps({
    open: Boolean, busy: Boolean, storageApi: Object, operationError: String, linkedFolder: Object,
    initialMode: { type: String, default: 'browse' }, importing: Boolean, canContinue: Boolean, importProgress: String,
});
const emit = defineEmits(['close', 'link', 'create', 'import-linked', 'pause-import']);
const root = { id: 'root', name: 'My Drive' };
const dialog = ref(null);
const path = ref([root]);
const folders = ref([]);
const cursor = ref(null);
const loading = ref(false);
const error = ref('');
const name = ref('');
const mode = ref('browse');
const nameInput = ref(null);
const pendingChange = ref(null);
let controller;
let previousFocus;

async function browse(nextPath, append = false) {
    controller?.abort();
    const request = new AbortController();
    controller = request;
    loading.value = true;
    error.value = '';
    try {
        const { data, meta } = await props.storageApi.folders(nextPath.at(-1).id, append ? cursor.value : null, 50, { signal: request.signal });
        if (request.signal.aborted) return;
        if (append && meta?.next_cursor === cursor.value) {
            cursor.value = null;
            throw new Error('Drive repeated a folder page. Reopen this folder to refresh.');
        }
        path.value = nextPath;
        const items = append ? [...folders.value, ...data] : data;
        folders.value = Array.from(new Map(items.map(folder => [folder.external_folder_id, folder])).values());
        cursor.value = meta?.next_cursor || null;
    } catch (failure) {
        if (!request.signal.aborted) error.value = failure.message || 'Unable to list Drive folders.';
    } finally {
        if (controller === request) loading.value = false;
    }
}

async function switchMode(nextMode) {
    pendingChange.value = null;
    controller?.abort();
    loading.value = false;
    mode.value = nextMode;
    if (nextMode === 'browse') void browse(path.value);
    else {
        await nextTick();
        if (props.open) nameInput.value?.focus();
    }
}

function applyChange(folder, importAfter = false) {
    if (requiresFolderChangeConfirmation(props.linkedFolder, typeof folder === 'string' ? null : folder.id)) {
        pendingChange.value = { folder, importAfter };
        return;
    }
    submitChange(folder, importAfter);
}

function submitChange(folder, importAfter) {
    pendingChange.value = null;
    if (typeof folder === 'string') emit('create', folder);
    else emit('link', folder, importAfter);
}

watch(() => props.open, async open => {
    if (!open) {
        controller?.abort();
        dialog.value?.close();
        previousFocus?.focus();
        return;
    }
    previousFocus = document.activeElement;
    path.value = [root];
    folders.value = [];
    cursor.value = null;
    name.value = '';
    await nextTick();
    if (!props.open) return;
    dialog.value.showModal();
    void switchMode(props.initialMode);
});

onBeforeUnmount(() => controller?.abort());
</script>

<template>
    <dialog ref="dialog" class="pixera-modal pixera-modal-wide gallery-drive-dialog" aria-labelledby="drive-folder-title" @cancel.prevent="!busy && emit('close')">
        <header class="pixera-modal-head">
            <h2 id="drive-folder-title">{{ linkedFolder ? 'Import from Drive' : mode === 'create' ? 'Create a Google Drive folder' : 'Select a Google Drive folder' }}</h2>
            <UiButton variant="ghost" class="gallery-icon-button" :disabled="busy" aria-label="Close folder picker" @click="emit('close')"><AppIcon name="close" /></UiButton>
        </header>
        <div class="admin-form">
            <div v-if="linkedFolder" class="gallery-folder-current">
                <div><strong>{{ linkedFolder.folder_name }}</strong><p class="gallery-meta-line">Linked folder</p></div>
                <UiButton :disabled="busy || Boolean(pendingChange)" @click="emit('import-linked', false)">
                    {{ canContinue ? 'Continue import' : 'Import from linked folder' }}
                </UiButton>
            </div>
            <div v-if="importProgress || importing" class="gallery-folder-progress">
                <p class="gallery-meta-line" role="status">{{ importProgress }}</p>
                <UiButton v-if="importing" variant="secondary" @click="emit('pause-import')">Pause import</UiButton>
                <UiButton v-else-if="operationError && canContinue" variant="secondary" :disabled="busy" @click="emit('import-linked', true)">Start new import</UiButton>
            </div>
            <p v-if="operationError" class="error-callout" role="alert">{{ operationError }}</p>
            <div v-if="pendingChange" class="gallery-folder-confirm" role="group" aria-label="Confirm folder change">
                <p>Change the linked folder to <strong>{{ pendingChange.folder.name || pendingChange.folder }}</strong>? Future uploads and synchronization will use this folder.</p>
                <div class="admin-actions">
                    <UiButton variant="secondary" @click="pendingChange = null">Keep current folder</UiButton>
                    <UiButton @click="submitChange(pendingChange.folder, pendingChange.importAfter)">Confirm folder change</UiButton>
                </div>
            </div>
            <template v-else-if="mode === 'browse'">
                <div class="gallery-toolbar">
                    <nav aria-label="Drive folder path" class="gallery-folder-breadcrumb">
                        <UiButton v-if="path.length > 1" variant="ghost" :disabled="busy || loading" @click="browse(path.slice(0, -1))">Back</UiButton>
                        <template v-for="(folder, index) in path" :key="folder.id">
                            <span v-if="index" aria-hidden="true">/</span>
                            <span v-if="index === path.length - 1" aria-current="location">{{ folder.name }}</span>
                            <button v-else type="button" class="link-button" :disabled="busy || loading" @click="browse(path.slice(0, index + 1))">{{ folder.name }}</button>
                        </template>
                    </nav>
                    <UiButton variant="secondary" :disabled="busy" @click="switchMode('create')">Create folder</UiButton>
                </div>
                <p v-if="error" class="error-callout" role="alert">{{ error }}</p>
                <p v-if="loading" class="admin-loading" role="status"><LoadingIndicator /> Loading folders…</p>
                <EmptyState v-else-if="!folders.length && !error" :title="path.length === 1 ? 'No folders in My Drive' : 'No subfolders'"
                    :description="path.length === 1 ? 'Create a folder to start organizing your photographs.' : 'You can link this folder for your gallery.'" />
                <ul v-if="folders.length" class="gallery-folder-list">
                    <li v-for="folder in folders" :key="folder.external_folder_id">
                        <button type="button" class="gallery-folder-item" :disabled="busy || loading"
                            @click="browse([...path, { id: folder.external_folder_id, name: folder.name, writable: folder.writable }])">
                            <AppIcon name="folder" /><span><strong>{{ folder.name }}</strong><small>{{ folder.writable ? 'Uploads permitted' : 'Import only' }}</small></span>
                            <AppIcon name="arrow" />
                        </button>
                    </li>
                </ul>
                <UiButton v-if="cursor" variant="secondary" :disabled="busy || loading" @click="browse(path, true)">Load more</UiButton>
                <div v-if="path.length > 1" class="pixera-modal-foot gallery-folder-actions">
                    <UiButton variant="secondary" :disabled="busy || loading" @click="applyChange(path.at(-1))">Link folder</UiButton>
                    <UiButton :disabled="busy || loading" @click="applyChange(path.at(-1), true)">Link &amp; import</UiButton>
                </div>
            </template>
            <form v-else class="admin-form" @submit.prevent="name.trim() && applyChange(name.trim())">
                <TextInput id="drive-folder-name" required ref="nameInput" v-model="name" label="New Pixera folder in My Drive" maxlength="255" :disabled="busy" />
                <div class="admin-actions">
                    <UiButton variant="secondary" :disabled="busy" @click="switchMode('browse')">Browse folders</UiButton>
                    <UiButton type="submit" :disabled="busy || !name.trim()">Create &amp; link</UiButton>
                </div>
            </form>
        </div>
    </dialog>
</template>
