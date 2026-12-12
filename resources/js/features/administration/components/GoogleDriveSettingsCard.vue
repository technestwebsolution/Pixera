<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import DriveFolderPicker from '../../galleries/components/DriveFolderPicker.vue';
import DriveUploadDialog from '../../galleries/components/DriveUploadDialog.vue';
import driveLogo from '../../galleries/components/google-drive.png';
import { continueDriveImport, newDriveImport } from '../../galleries/driveImport.js';
import { driveConnectionState } from '../../galleries/drivePresentation.js';
import { useDriveUploads } from '../../galleries/useDriveUploads.js';

const props = defineProps({
    storageApi: Object, galleryApi: Object, canView: Boolean, canManage: Boolean,
    galleryId: { type: String, default: '' }, archived: Boolean,
});
const emit = defineEmits(['changed']);
const status = ref(null);
const sync = ref(null);
const writable = ref(false);
const loading = ref(false);
const busy = ref(false);
const error = ref('');
const pickerOpen = ref(false);
const pickerMode = ref('browse');
const uploadOpen = ref(false);
const disconnectOpen = ref(false);
const importRun = ref(null);
const importing = ref(false);
const linkedFolder = computed(() => sync.value?.linked_folder);
const limits = computed(() => status.value?.upload_limits);
const connectionState = computed(() => driveConnectionState(status.value, sync.value));
const connected = computed(() => connectionState.value === 'connected');
const canEditGallery = computed(() => props.canManage && !props.archived && connected.value);
const reconnectRequired = computed(() => connectionState.value === 'reconnect');
const connectionLabel = computed(() => connected.value ? 'Connected' : reconnectRequired.value ? 'Reconnect required' : 'Disconnected');
const importCanContinue = computed(() => {
    if (!importRun.value) return Boolean(sync.value?.manual_import_pending);
    const { key, state } = importRun.value;
    return key === destinationKey() && !state.complete && !state.invalidCursor;
});
const importProgress = computed(() => {
    if (!importRun.value) return '';
    const { state } = importRun.value;
    const { imported, existing, updated, unsupported, failed } = state.counts;
    const phase = importing.value ? 'Importing' : state.complete ? 'Import finished' : 'Import paused';
    return [phase, state.pages + (state.pages === 1 ? ' page' : ' pages'), imported + ' new', existing + ' existing',
        updated + ' updated', unsupported + ' unsupported', failed + ' failed'].join(' · ');
});

let scope;
let pollTimer;
let syncRequest;
let importRequest;

function destinationKey() {
    const context = props.storageApi?.captureContext();
    return JSON.stringify([context?.agencyId, context?.tenantGeneration, props.galleryId, linkedFolder.value?.id,
        sync.value?.connection_generation, sync.value?.gallery_generation]);
}

function currentDestination() {
    if (!canEditGallery.value || !linkedFolder.value?.id || !writable.value || !props.galleryApi) return null;
    return Object.freeze({
        api: props.storageApi, context: props.storageApi.captureContext(), key: destinationKey(),
        galleryId: props.galleryId, folderId: linkedFolder.value.id,
        connectionGeneration: sync.value.connection_generation, galleryGeneration: sync.value.gallery_generation,
    });
}

const { entries, completed, failed, selectionError, addFiles, retry, cancel, clearFinished, reset, isActive } = useDriveUploads({
    currentDestination, limits, galleryApi: () => props.galleryApi, onRegistered: () => emit('changed'),
});
const activeCount = computed(() => entries.value.filter(isActive).length);
const canUpload = computed(() => Boolean(currentDestination() && limits.value));

function openUpload() {
    if (canUpload.value) uploadOpen.value = true;
}

defineExpose({ openUpload, canUpload });

function receiveFiles(files) {
    if (!busy.value && files?.length) addFiles(files);
}

function openPicker(mode = 'browse') {
    if (!canEditGallery.value || busy.value) return;
    error.value = '';
    pickerMode.value = mode;
    pickerOpen.value = true;
}

function closePicker() {
    pickerOpen.value = false;
    error.value = '';
}

function startImport(restart = false) {
    void perform(owner => runImport(owner, restart), 'Unable to import Drive photographs.');
}

function pauseImport() {
    importRequest?.abort();
}

function schedulePoll() {
    clearTimeout(pollTimer);
    if (!scope || scope.signal.aborted || !props.galleryId || !status.value?.connected) return;
    pollTimer = setTimeout(() => {
        if (document.visibilityState === 'hidden') schedulePoll();
        else void loadSync();
    }, sync.value?.sync_running || sync.value?.thumbnails?.pending > 0 ? 4000 : 30000);
}

function revision(value) {
    return JSON.stringify([value?.linked_folder?.id, value?.linked_folder?.last_synced_at, value?.sync_running,
        value?.reconnection_required, value?.connection_generation, value?.counts, value?.thumbnails?.ready, value?.thumbnails?.pending]);
}

async function loadSync(verifyUpload = false, notify = true) {
    const owner = scope;
    if (!owner || owner.signal.aborted) return;
    const { api, galleryId, context, signal } = owner;
    syncRequest?.abort();
    const request = new AbortController();
    syncRequest = request;
    const combined = AbortSignal.any([signal, request.signal]);
    try {
        const response = galleryId
            ? await api.syncStatus(galleryId, { verifyUpload, context, signal: combined })
            : await api.agencySyncStatus();
        if (combined.aborted) return;
        const previous = sync.value;
        const key = destinationKey();
        sync.value = response.data;
        const changed = key !== destinationKey();
        if (changed || !connected.value) {
            reset();
            writable.value = false;
        }
        const permission = response.data?.linked_folder?.writable;
        if (typeof permission === 'boolean') writable.value = permission;
        if (changed && galleryId && !verifyUpload && canEditGallery.value && linkedFolder.value) {
            void loadSync(true, false);
        }
        if (notify && galleryId && previous && revision(previous) !== revision(sync.value)) emit('changed');
    } catch (failure) {
        if (!combined.aborted && verifyUpload) error.value = failure.message || 'Unable to verify the linked folder.';
    } finally {
        if (!combined.aborted) schedulePoll();
    }
}

async function loadStatus() {
    const owner = scope;
    loading.value = true;
    error.value = '';
    try {
        const response = await owner.api.status({ signal: owner.signal, context: owner.context });
        if (owner.signal.aborted) return;
        status.value = response.data;
        if (status.value?.integration_enabled) await loadSync(Boolean(owner.galleryId && props.canManage), false);
    } catch (failure) {
        if (!owner.signal.aborted) error.value = failure.message || 'Unable to load Google Drive.';
    } finally {
        if (!owner.signal.aborted) loading.value = false;
    }
}

async function perform(action, fallback) {
    if (!scope || !props.canManage || busy.value) return;
    const owner = scope;
    busy.value = true;
    error.value = '';
    try {
        await action(owner);
    } catch (failure) {
        if (!owner.signal.aborted) error.value = failure.message || fallback;
    } finally {
        if (!owner.signal.aborted) busy.value = false;
    }
}

function connect() {
    void perform(async ({ api, galleryId, signal, context }) => {
        const path = galleryId ? '/galleries/' + encodeURIComponent(galleryId) : '/settings/google-drive';
        const response = await api.connect(path, { signal, context });
        if (!signal.aborted && response.data?.authorization_url) window.location.assign(response.data.authorization_url);
    }, 'Unable to connect Google Drive.');
}

function disconnect() {
    void perform(async ({ api, signal, context }) => {
        await api.disconnect({ signal, context });
        if (signal.aborted) return;
        disconnectOpen.value = false;
        await loadStatus();
    }, 'Unable to disconnect Google Drive.');
}

function updateFolder(folder, importAfter = false) {
    void perform(async ({ api, galleryId, signal, context }) => {
        if (!canEditGallery.value) return;
        const response = typeof folder === 'string'
            ? await api.createFolder(galleryId, folder, { signal, context })
            : await api.linkFolder(galleryId, folder.id, folder.name, { signal, context });
        if (signal.aborted) return;
        writable.value = false;
        if (!importAfter) pickerOpen.value = false;
        importRun.value = null;
        await loadSync(true, false);
        if (signal.aborted) return;
        emit('changed');
        if (importAfter) {
            if (response.data?.linked_folder_id !== linkedFolder.value?.id) throw new Error('Folder linked. Reopen the gallery before importing.');
            await runImport(scope, true);
        }
    }, 'Unable to update the gallery folder.');
}

async function runImport(owner, restart = false) {
    if (!canEditGallery.value || !linkedFolder.value || importing.value) return;
    const key = destinationKey();
    if (restart || importRun.value?.key !== key || importRun.value?.state.complete || importRun.value?.state.invalidCursor) {
        importRun.value = { key, state: newDriveImport() };
    }
    const { state } = importRun.value;
    const { api, context, galleryId, signal: scopeSignal } = owner;
    const request = new AbortController();
    importRequest = request;
    const signal = AbortSignal.any([scopeSignal, request.signal]);
    const folderId = linkedFolder.value.id;
    const connectionGeneration = sync.value.connection_generation;
    const galleryGeneration = sync.value.gallery_generation;
    importing.value = true;
    const startPages = state.pages;
    try {
        await continueDriveImport(state, cursor => {
            if (key !== destinationKey()) throw new Error('Gallery storage changed. Start a new import.');
            return api.importFolder(galleryId, folderId, cursor, {
                signal, context, connectionGeneration, galleryGeneration,
                resume: !restart && state.pages === 0 && sync.value.manual_import_pending,
            });
        }, { signal });
    } catch (failure) {
        if (!request.signal.aborted) throw failure;
    } finally {
        if (importRequest === request) importRequest = null;
        if (!scopeSignal.aborted) {
            importing.value = false;
            if (state.pages !== startPages || request.signal.aborted) {
                await loadSync(false, false);
                if (!scopeSignal.aborted) emit('changed');
            }
        }
    }
}

function syncNow() {
    void perform(async ({ api, galleryId, signal, context }) => {
        await api.triggerSync(galleryId, false, { signal, context });
        if (!signal.aborted) await loadSync();
    }, 'Unable to queue synchronization.');
}

function stop() {
    scope?.controller.abort();
    syncRequest?.abort();
    clearTimeout(pollTimer);
    reset();
}

watch(() => {
    const context = props.storageApi?.captureContext();
    return [props.storageApi, props.canView, props.canManage, props.galleryId, props.archived, context?.agencyId, context?.tenantGeneration];
}, () => {
    stop();
    status.value = null;
    sync.value = null;
    writable.value = false;
    pickerOpen.value = false;
    uploadOpen.value = false;
    disconnectOpen.value = false;
    importing.value = false;
    importRun.value = null;
    busy.value = false;
    if (!props.canView || !props.storageApi) return;
    const controller = new AbortController();
    const api = props.storageApi;
    scope = { controller, signal: controller.signal, api, context: api.captureContext(), galleryId: props.galleryId };
    void loadStatus();
}, { immediate: true, flush: 'sync' });

onBeforeUnmount(stop);
</script>

<template>
    <UiCard v-if="galleryId && canView && storageApi" class="gallery-reference-card gallery-drive-card" aria-label="Google Drive storage">
        <div class="gallery-drive-heading">
            <div class="gallery-drive-provider">
                <img :src="driveLogo" alt="" width="32" height="32">
                <div>
                    <h2>Google Drive</h2>
                    <p v-if="loading" role="status">Checking Google Drive…</p>
                    <p v-else-if="status?.integration_enabled && !connected">Connect your Google account to upload and import photographs.</p>
                    <p v-else-if="connected && linkedFolder">{{ linkedFolder.folder_name }}</p>
                    <p v-else-if="connected">Select a Google Drive folder for this gallery.</p>
                    <p v-else>Google Drive storage is unavailable.</p>
                </div>
            </div>
            <span v-if="!loading && status?.integration_enabled" class="gallery-drive-connection" :class="{ 'is-connected': connected }" role="status">
                <AppIcon v-if="connected" name="checkCircle" />{{ connectionLabel }}
            </span>
        </div>

        <template v-if="!loading && status?.integration_enabled">
            <div v-if="canManage && !archived" class="gallery-drive-actions">
                <template v-if="connected && linkedFolder">
                    <UiButton :disabled="!canUpload || busy" @click="openUpload"><AppIcon name="upload" />Upload photos</UiButton>
                    <UiButton variant="secondary" :disabled="busy" @click="openPicker('browse')"><AppIcon name="folder" />Import from Drive</UiButton>
                </template>
                <template v-else-if="connected">
                    <UiButton :disabled="busy" @click="openPicker('browse')"><AppIcon name="folder" />Select folder</UiButton>
                    <UiButton variant="secondary" :disabled="busy" @click="openPicker('create')"><AppIcon name="plus" />Create folder</UiButton>
                </template>
                <UiButton v-else :loading="busy" @click="connect">{{ reconnectRequired ? 'Reconnect Google Drive' : 'Connect Google Drive' }}</UiButton>
            </div>
            <div v-if="connected && linkedFolder" class="gallery-drive-sync">
                <span role="status" :title="linkedFolder.last_synced_at ? 'Last synced ' + new Date(linkedFolder.last_synced_at).toLocaleString() : undefined">
                    {{ sync?.sync_running ? 'Synchronizing photographs…' : linkedFolder.last_error_code ? 'Synchronization needs attention' :
                        sync?.sync_enabled ? 'Automatic synchronization enabled' : 'Automatic synchronization disabled' }}
                </span>
                <UiButton v-if="canEditGallery && sync?.sync_enabled" variant="ghost" class="gallery-sync-button"
                    :disabled="busy || sync.sync_running" @click="syncNow"><AppIcon name="refresh" />Sync now</UiButton>
            </div>
            <p v-if="canEditGallery && linkedFolder && !writable" class="gallery-drive-note">Imports are available. Uploads require a writable folder.</p>
            <p v-else-if="archived" class="gallery-drive-note">Restore this gallery in Settings to change its storage.</p>
            <p v-else-if="!canManage" class="gallery-drive-note">This gallery is read-only for your account.</p>
            <p v-if="importProgress && !pickerOpen" class="gallery-drive-note" role="status">{{ importProgress }}</p>
            <div v-if="entries.length && !uploadOpen" class="gallery-drive-progress">
                <p role="status">{{ completed }} ready · {{ failed }} need attention<span v-if="activeCount"> · {{ activeCount }} in queue</span></p>
                <UiButton :disabled="!canUpload" variant="ghost" class="gallery-sync-button" @click="openUpload">View uploads</UiButton>
            </div>
        </template>
        <p v-if="error && !pickerOpen" role="alert" class="error-callout">{{ error }}</p>

        <DriveUploadDialog :open="uploadOpen" :disabled="!canUpload || busy" :limits="limits" :entries="entries"
            :completed="completed" :failed="failed" :active-count="activeCount" :selection-error="selectionError" :is-active="isActive"
            @close="uploadOpen = false" @files="receiveFiles" @cancel="cancel" @retry="retry" @clear="clearFinished" />
        <DriveFolderPicker :open="pickerOpen" :initial-mode="pickerMode" :busy="busy" :storage-api="storageApi"
            :operation-error="error" :linked-folder="linkedFolder" :importing="importing" :can-continue="importCanContinue"
            :import-progress="importProgress" @close="closePicker" @link="updateFolder" @create="updateFolder"
            @import-linked="startImport" @pause-import="pauseImport" />
    </UiCard>

    <section v-else-if="canView && storageApi" class="admin-form" aria-label="Google Drive storage">
        <div class="gallery-toolbar">
            <div>
                <h3>Google Drive</h3>
                <p v-if="loading" class="gallery-meta-line" role="status"><LoadingIndicator /> Checking Google Drive…</p>
                <p v-else-if="status?.integration_enabled" class="gallery-meta-line">
                    {{ connectionLabel }}<span v-if="status.account_email"> · {{ status.account_email }}</span>
                </p>
                <p v-else class="gallery-meta-line">Google Drive storage is unavailable.</p>
                <p v-if="linkedFolder?.last_synced_at" class="gallery-meta-line">Last synced {{ new Date(linkedFolder.last_synced_at).toLocaleString() }}</p>
            </div>
            <div v-if="status?.integration_enabled && canManage" class="admin-actions">
                <UiButton :disabled="busy" @click="connect">{{ connected || reconnectRequired ? 'Reconnect' : 'Connect Google Drive' }}</UiButton>
                <UiButton v-if="status.connected" variant="secondary" :disabled="busy" @click="disconnectOpen = true">Disconnect</UiButton>
            </div>
        </div>
        <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
        <p v-if="sync?.sync_running" role="status">Synchronizing photographs…</p>
        <p v-else-if="linkedFolder?.last_error_code" role="status">Drive synchronization needs attention.</p>
        <ConfirmDialog :open="disconnectOpen" :working="busy"
            message="Disconnect Google Drive? Pixera will stop importing, syncing and accessing your Drive originals."
            @cancel="disconnectOpen = false" @confirm="disconnect" />
    </section>
</template>
