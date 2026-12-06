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
const linkedFolder = ref(null);
const importSummary = ref(null);
const uploadProgress = ref(0);
let pollTimer = null;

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
    busy.value = true;
    error.value = '';
    try {
        const result = await props.storageApi.folders('root');
        folders.value = result.data || [];
    } catch (failure) {
        error.value = failure?.message || 'Unable to browse Google Drive folders.';
    } finally {
        busy.value = false;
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

async function handleUploadChange(event) {
    const file = event.target?.files?.[0];
    if (!file || !props.storageApi || !props.canManage || !props.galleryId || busy.value) return;
    busy.value = true;
    error.value = '';
    uploadProgress.value = 15;
    try {
        const checksumBuffer = await crypto.subtle.digest('SHA-256', await file.arrayBuffer());
        const checksum = Array.from(new Uint8Array(checksumBuffer)).map(b => b.toString(16).padStart(2, '0')).join('');
        const intent = await props.storageApi.createUploadIntent(props.galleryId, {
            idempotency_key: crypto.randomUUID(),
            original_filename: file.name,
            mime_type: file.type || 'image/jpeg',
            expected_byte_size: file.size,
            expected_checksum: checksum,
        });
        uploadProgress.value = 50;
        await props.storageApi.uploadFile(props.galleryId, intent.data.upload_intent_id, file);
        uploadProgress.value = 100;
    } catch (failure) {
        error.value = failure?.message || 'Upload to Google Drive could not be completed.';
        uploadProgress.value = 0;
    } finally {
        busy.value = false;
        if (event.target) event.target.value = '';
    }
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

            <div v-if="folders.length" class="table-scroll">
                <table class="admin-table">
                    <thead><tr><th>Folder</th><th>Actions</th></tr></thead>
                    <tbody>
                        <tr v-for="folder in folders" :key="folder.external_folder_id">
                            <td>{{ folder.name }}</td>
                            <td><UiButton v-if="canManage && galleryId" variant="secondary" :disabled="busy" @click="selectAndImport(folder)">Link &amp; import</UiButton></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p v-if="importSummary" role="status" class="success-callout">
                Imported {{ importSummary.imported }} photo(s) ({{ importSummary.skipped }} skipped).
            </p>

            <div v-if="statusData.connected && canManage && galleryId" class="admin-actions">
                <label class="button button-secondary">
                    Upload photo to Google Drive
                    <input type="file" accept="image/jpeg,image/png,image/webp" class="file-input" :disabled="busy" @change="handleUploadChange" />
                </label>
                <span v-if="uploadProgress > 0" role="status">Upload progress: {{ uploadProgress }}%</span>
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
