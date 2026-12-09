<script setup>
import { onUnmounted, ref, watch } from 'vue';
import UiButton from '../../../components/ui/UiButton.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import FaceIndexingProgressCard from './FaceIndexingProgressCard.vue';

const props = defineProps({
    storageApi: { type: Object, default: null },
    canView: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    galleryId: { type: String, default: '' },
});

const loading = ref(false);
const busy = ref(false);
const error = ref('');
const statusData = ref(null);
const syncData = ref(null);
const folders = ref([]);
const folderPath = ref([{ id: 'root', name: 'My Drive' }]);
const folderCursor = ref(null);
const foldersLoading = ref(false);
const linkedFolder = ref(null);
const importSummary = ref(null);
const newFolderName = ref('');
const uploadQueue = ref([]);
const activeUploads = ref(0);
const maxConcurrentUploads = 2;
let uploadSequence = 0;
let pollTimer = null;
let folderRequest = 0;

function stopPolling() {
    if (pollTimer !== null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

function effectiveGalleryId() {
    return props.galleryId || syncData.value?.primary_gallery_id || '';
}

function schedulePollingIfActive() {
    stopPolling();
    if (!props.storageApi || !props.canView) return;
    if (!props.galleryId && typeof props.storageApi.agencySyncStatus !== 'function') return;
    const isRunning = Boolean(syncData.value?.sync_running || (syncData.value?.thumbnails?.pending ?? 0) > 0);
    if (!isRunning) return;
    pollTimer = setInterval(() => {
        if (typeof document !== 'undefined' && document.visibilityState === 'hidden') return;
        loadSyncStatus();
    }, 5000);
}

async function loadSyncStatus() {
    if (!props.storageApi || !props.canView) {
        syncData.value = null;
        stopPolling();
        return;
    }
    try {
        const result = props.galleryId
            ? await props.storageApi.syncStatus(props.galleryId)
            : (typeof props.storageApi.agencySyncStatus === 'function'
                ? await props.storageApi.agencySyncStatus()
                : { data: null });
        syncData.value = result.data || null;
        schedulePollingIfActive();
    } catch {
        stopPolling();
    }
}

async function loadStatus() {
    if (!props.storageApi || !props.canView) return;
    loading.value = true;
    error.value = '';
    try {
        const result = await props.storageApi.status();
        statusData.value = result.data || null;
        await loadSyncStatus();
    } catch (failure) {
        if (failure?.status === 503 || failure?.status === 404) {
            statusData.value = { integration_enabled: false, connected: false, status: 'disabled' };
        } else {
            error.value = failure?.message || 'Unable to load Google Drive status.';
        }
    } finally {
        loading.value = false;
    }
}

async function startConnect() {
    if (!props.storageApi || !props.canManage || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const result = await props.storageApi.connect('/settings/agency');
        if (result.data?.authorization_url) {
            window.location.assign(result.data.authorization_url);
        }
    } catch (failure) {
        error.value = failure?.message || 'Unable to initiate Google Drive authorization.';
    } finally {
        busy.value = false;
    }
}

async function disconnectDrive() {
    if (!props.storageApi || !props.canManage || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await props.storageApi.disconnect();
        folders.value = [];
        linkedFolder.value = null;
        await loadStatus();
    } catch (failure) {
        error.value = failure?.message || 'Unable to disconnect Google Drive.';
    } finally {
        busy.value = false;
    }
}

async function loadFolders() {
    if (!props.storageApi || !props.canView || busy.value) return;
    const requestId = ++folderRequest;
    foldersLoading.value = true;
    error.value = '';
    try {
        folderPath.value = [{ id: 'root', name: 'My Drive' }];
        const result = await props.storageApi.folders('root', null, 50);
        if (requestId !== folderRequest) return;
        folders.value = result.data || [];
        folderCursor.value = result.meta?.next_cursor || null;
    } catch (failure) {
        error.value = failure?.message || 'Unable to browse Google Drive folders.';
    } finally {
        foldersLoading.value = false;
    }
}

async function openFolder(folder) {
    if (!props.storageApi || foldersLoading.value) return;
    const requestId = ++folderRequest;
    foldersLoading.value = true;
    error.value = '';
    try {
        const result = await props.storageApi.folders(folder.external_folder_id, null, 50);
        if (requestId !== folderRequest) return;
        folderPath.value.push({ id: folder.external_folder_id, name: folder.name });
        folders.value = result.data || [];
        folderCursor.value = result.meta?.next_cursor || null;
    } catch (failure) {
        error.value = failure?.message || 'Unable to open this Google Drive folder.';
    } finally {
        foldersLoading.value = false;
    }
}

async function loadMoreFolders() {
    if (!folderCursor.value || foldersLoading.value) return;
    const requestId = ++folderRequest;
    foldersLoading.value = true;
    try {
        const current = folderPath.value.at(-1)?.id || 'root';
        const result = await props.storageApi.folders(current, folderCursor.value, 50);
        if (requestId !== folderRequest) return;
        folders.value.push(...(result.data || []));
        folderCursor.value = result.meta?.next_cursor || null;
    } catch (failure) {
        error.value = failure?.message || 'Unable to load more folders.';
    } finally {
        foldersLoading.value = false;
    }
}

async function goToFolder(index) {
    if (index === folderPath.value.length - 1 || foldersLoading.value) return;
    const requestId = ++folderRequest;
    foldersLoading.value = true;
    error.value = '';
    try {
        const target = folderPath.value[index];
        const result = await props.storageApi.folders(target.id, null, 50);
        if (requestId !== folderRequest) return;
        folderPath.value = folderPath.value.slice(0, index + 1);
        folders.value = result.data || [];
        folderCursor.value = result.meta?.next_cursor || null;
    } catch (failure) {
        error.value = failure?.message || 'Unable to return to this folder.';
    } finally {
        foldersLoading.value = false;
    }
}

async function selectAndImport(folder) {
    if (!props.storageApi || !props.canManage || !props.galleryId || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const linked = await props.storageApi.linkFolder(props.galleryId, folder.external_folder_id, folder.name);
        linkedFolder.value = linked.data || null;
        if (linkedFolder.value?.linked_folder_id) {
            const imported = await props.storageApi.importFolder(props.galleryId, linkedFolder.value.linked_folder_id);
            importSummary.value = imported.data || null;
        }
    } catch (failure) {
        error.value = failure?.message || 'Unable to link or import selected folder.';
    } finally {
        busy.value = false;
    }
}

async function createAndLinkFolder() {
    if (!newFolderName.value.trim() || !props.storageApi || !props.canManage || !props.galleryId || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const result = await props.storageApi.createFolder(props.galleryId, newFolderName.value.trim());
        linkedFolder.value = result.data || null;
        newFolderName.value = '';
    } catch (failure) {
        error.value = failure?.message || 'Unable to create a Google Drive gallery folder.';
    } finally {
        busy.value = false;
    }
}

function addFiles(event) {
    const files = Array.from(event.target?.files || event.dataTransfer?.files || []);
    if (event.target) event.target.value = '';
    if (!props.storageApi || !props.canManage || !props.galleryId) return;
    uploadQueue.value.push(...files.map(file => ({ id: `${Date.now()}-${uploadSequence++}`, file, status: 'queued', progress: 0, controller: null })));
    void processUploadQueue();
}

async function processUploadQueue() {
    while (activeUploads.value < maxConcurrentUploads) {
        const item = uploadQueue.value.find(candidate => candidate.status === 'queued' || candidate.status === 'retry');
        if (!item) return;
        activeUploads.value++;
        void uploadItem(item).finally(() => {
            activeUploads.value--;
            void processUploadQueue();
        });
    }
}

async function uploadItem(item) {
    item.status = 'hashing';
    item.controller = new AbortController();
    try {
        const checksumBuffer = await crypto.subtle.digest('SHA-256', await item.file.arrayBuffer());
        const checksum = Array.from(new Uint8Array(checksumBuffer)).map(byte => byte.toString(16).padStart(2, '0')).join('');
        const intent = await props.storageApi.createUploadIntent(props.galleryId, {
            idempotency_key: item.id,
            original_filename: item.file.name,
            mime_type: item.file.type || 'image/jpeg',
            expected_byte_size: item.file.size,
            expected_checksum: checksum,
        });
        item.status = 'uploading';
        await props.storageApi.uploadFile(props.galleryId, intent.data.upload_intent_id, item.file, {
            signal: item.controller.signal,
            onProgress: (loaded, total) => { item.progress = total > 0 ? Math.round((loaded / total) * 100) : 0; },
        });
        item.status = 'ready';
        item.progress = 100;
    } catch (failure) {
        item.status = failure?.message === 'Upload cancelled.' ? 'cancelled' : 'failed';
        item.error = failure?.message || 'Upload could not be completed.';
    } finally {
        item.controller = null;
    }
}

function cancelUpload(item) {
    if (item.controller) item.controller.abort();
    else item.status = 'cancelled';
}

function retryUpload(item) {
    item.status = 'retry';
    item.error = '';
    void processUploadQueue();
}

async function triggerManualSync() {
    const targetGalleryId = effectiveGalleryId();
    if (!props.storageApi || !props.canManage || !targetGalleryId || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await props.storageApi.triggerSync(targetGalleryId, false);
        await loadSyncStatus();
    } catch (failure) {
        error.value = failure?.message || 'Unable to queue Google Drive synchronization.';
    } finally {
        busy.value = false;
    }
}

watch(() => [props.canView, props.storageApi, props.galleryId], loadStatus, { immediate: true });
onUnmounted(stopPolling);
</script>

<template>
    <section v-if="canView && storageApi" class="admin-form" aria-label="Google Drive storage">
        <h2>Google Drive storage</h2>
        <p>Keep original high-resolution gallery photographs stored in your studio's connected Google Drive account.</p>

        <div v-if="loading" role="status" class="admin-loading"><LoadingIndicator />Checking storage status…</div>
        <p v-if="error" role="alert" class="error-callout">{{ error }}</p>

        <template v-if="statusData && !statusData.integration_enabled">
            <EmptyState title="Google Drive integration disabled" description="Integration stays disabled until approved OAuth credentials and storage policy checks are enabled." />
        </template>

        <template v-else-if="statusData">
            <div class="admin-actions">
                <span class="status-pill">{{ statusData.status }}</span>
                <span v-if="statusData.account_email">{{ statusData.account_email }}</span>
            </div>
            <p v-if="statusData.granted_scopes?.length"><small>Granted scopes: {{ statusData.granted_scopes.join(', ') }}</small></p>

            <div v-if="canManage" class="admin-actions">
                <UiButton v-if="!statusData.connected" :loading="busy" @click="startConnect">Connect Google Drive</UiButton>
                <template v-else>
                    <UiButton variant="secondary" :disabled="busy" @click="startConnect">Reconnect</UiButton>
                    <UiButton variant="secondary" :disabled="busy" @click="disconnectDrive">Disconnect</UiButton>
                    <UiButton variant="secondary" :disabled="busy" @click="loadFolders">Browse folders</UiButton>
                </template>
            </div>

            <div v-if="folders.length || folderPath.length > 1" class="admin-form" aria-label="Google Drive folder browser">
                <nav class="admin-actions" aria-label="Folder breadcrumb">
                    <button v-for="(crumb, index) in folderPath" :key="crumb.id" type="button" class="link-button" :disabled="index === folderPath.length - 1 || foldersLoading" @click="goToFolder(index)">
                        {{ crumb.name }}<span v-if="index < folderPath.length - 1"> / </span>
                    </button>
                </nav>
                <div v-if="foldersLoading" role="status" class="admin-loading"><LoadingIndicator />Loading folders…</div>
                <div v-if="!foldersLoading && !folders.length" class="admin-empty">This folder has no child folders.</div>
                <div v-if="folders.length" class="table-scroll">
                <table class="admin-table">
                    <thead><tr><th>Folder</th><th>Actions</th></tr></thead>
                    <tbody>
                        <tr v-for="folder in folders" :key="folder.external_folder_id">
                            <td>{{ folder.name }}</td>
                            <td class="admin-actions">
                                <UiButton variant="secondary" :disabled="foldersLoading" @click="openFolder(folder)">Open</UiButton>
                                <UiButton v-if="canManage && galleryId" variant="secondary" :disabled="busy || foldersLoading" @click="selectAndImport(folder)">Link &amp; import</UiButton>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
                <UiButton v-if="folderCursor" variant="secondary" :disabled="foldersLoading" @click="loadMoreFolders">Load more folders</UiButton>
            </div>

            <form v-if="statusData.connected && canManage && galleryId" class="admin-actions" @submit.prevent="createAndLinkFolder">
                <label>
                    Create app-owned gallery folder
                    <input v-model="newFolderName" type="text" maxlength="255" placeholder="Gallery folder name" :disabled="busy" />
                </label>
                <UiButton type="submit" :disabled="busy || !newFolderName.trim()">Create &amp; link</UiButton>
            </form>

            <p v-if="importSummary" role="status" class="success-callout">
                Imported {{ importSummary.imported }} photo(s) ({{ importSummary.skipped }} skipped).
            </p>

            <div v-if="statusData.connected && canManage && galleryId" class="admin-form" aria-label="Google Drive photo uploads">
                <div class="admin-actions">
                    <label class="button button-secondary">
                        Upload photos
                        <input type="file" multiple accept="image/jpeg,image/png,image/webp" class="file-input" :disabled="activeUploads >= maxConcurrentUploads" @change="addFiles" />
                    </label>
                    <span>Up to two transfers run at once.</span>
                </div>
                <div v-if="uploadQueue.length" class="table-scroll">
                    <table class="admin-table">
                        <thead><tr><th>Photo</th><th>Status</th><th>Progress</th><th>Action</th></tr></thead>
                        <tbody>
                            <tr v-for="item in uploadQueue" :key="item.id">
                                <td>{{ item.file.name }}</td>
                                <td>{{ item.status }}<small v-if="item.error"> · {{ item.error }}</small></td>
                                <td>{{ item.progress }}%</td>
                                <td class="admin-actions">
                                    <UiButton v-if="['failed', 'cancelled'].includes(item.status)" variant="secondary" @click="retryUpload(item)">Retry</UiButton>
                                    <UiButton v-if="['queued', 'retry', 'hashing', 'uploading'].includes(item.status)" variant="secondary" @click="cancelUpload(item)">Cancel</UiButton>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="syncData && syncData.integration_enabled" class="admin-form" aria-label="Google Drive synchronization status">
                <h3>Synchronization and thumbnail cache</h3>
                <p v-if="syncData.reconnection_required" role="alert" class="error-callout">
                    Google Drive reconnection required before background sync can resume.
                </p>
                <div class="admin-actions">
                    <span class="status-pill">{{ syncData.sync_running ? 'sync running' : (syncData.linked_folder?.sync_phase || 'idle') }}</span>
                    <span v-if="syncData.linked_folder">Linked folder: {{ syncData.linked_folder.folder_name }}</span>
                    <span v-if="syncData.linked_folder?.last_synced_at">Last synced: {{ syncData.linked_folder.last_synced_at }}</span>
                </div>
                <div class="table-scroll">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Discovered</th>
                                <th>Registered</th>
                                <th>Updated</th>
                                <th>Unavailable</th>
                                <th>Thumbnails Ready</th>
                                <th>Failed</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>{{ syncData.counts?.discovered ?? 0 }}</td>
                                <td>{{ syncData.counts?.registered ?? 0 }}</td>
                                <td>{{ syncData.counts?.updated ?? 0 }}</td>
                                <td>{{ syncData.counts?.unavailable ?? 0 }}</td>
                                <td>{{ syncData.thumbnails?.ready ?? 0 }} / {{ syncData.thumbnails?.total_assets ?? 0 }} ({{ syncData.thumbnails?.pending ?? 0 }} pending)</td>
                                <td>{{ syncData.counts?.failed ?? 0 }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p><small>Synchronization registers Full Gallery photographs and private thumbnails only; face recognition indexing remains inactive.</small></p>
                <div v-if="canManage && syncData.sync_enabled && syncData.linked_folder && (galleryId || syncData.primary_gallery_id) && !syncData.reconnection_required" class="admin-actions">
                    <UiButton variant="secondary" :disabled="busy || syncData.sync_running" @click="triggerManualSync">
                        Sync now
                    </UiButton>
                </div>
                <FaceIndexingProgressCard
                    :storage-api="storageApi"
                    :can-view="canView"
                    :can-manage="canManage"
                    :gallery-id="effectiveGalleryId()"
                />
            </div>
        </template>
    </section>
</template>
