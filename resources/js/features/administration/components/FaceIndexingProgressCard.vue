<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import UiButton from '../../../components/ui/UiButton.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';

const props = defineProps({
    storageApi: { type: Object, default: null },
    canView: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    galleryId: { type: String, default: '' },
});

const loading = ref(false);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const statusData = ref(null);
let pollTimer = null;

function stopPolling() {
    if (pollTimer !== null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

const isQueueActive = computed(() => {
    const counts = statusData.value?.counts;
    if (!counts) return false;
    return Number(counts.pending || 0) > 0 || Number(counts.processing || 0) > 0;
});

const statusLabel = computed(() => {
    if (!statusData.value?.integration_enabled) return 'disabled';
    if (!statusData.value?.processing_approved) return 'approval required';
    if (!statusData.value?.face_recognition_enabled || !statusData.value?.biometric_indexing_authorized) return 'authorization required';
    if (statusData.value.indexing_paused) return 'paused';
    if (isQueueActive.value) return 'indexing';
    if (statusData.value.gallery_indexing_ready) return 'ready';
    return 'idle';
});

function schedulePollingIfActive() {
    stopPolling();
    if (!props.storageApi || !props.canView || !props.galleryId) return;
    if (!statusData.value?.integration_enabled || !isQueueActive.value) return;

    pollTimer = setInterval(() => {
        if (typeof document !== 'undefined' && document.visibilityState === 'hidden') return;
        loadStatus(true);
    }, 5000);
}

async function loadStatus(silent = false) {
    if (!props.storageApi || !props.canView || !props.galleryId) {
        statusData.value = null;
        stopPolling();
        return;
    }
    if (typeof props.storageApi.faceIndexingStatus !== 'function') {
        return;
    }

    if (!silent) {
        loading.value = true;
        error.value = '';
    }

    try {
        const result = await props.storageApi.faceIndexingStatus(props.galleryId);
        statusData.value = result.data || null;
        schedulePollingIfActive();
    } catch (failure) {
        stopPolling();
        if (failure?.status === 503 || failure?.status === 404) {
            statusData.value = { integration_enabled: false };
        } else if (!silent) {
            error.value = failure?.message || 'Unable to load face indexing status.';
        }
    } finally {
        if (!silent) {
            loading.value = false;
        }
    }
}

async function runAction(actionFn, successFormatter, fallbackError) {
    if (!props.storageApi || !props.canManage || !props.galleryId || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        const result = await actionFn(props.galleryId);
        notice.value = successFormatter(result?.data || {});
        await loadStatus(true);
    } catch (failure) {
        error.value = failure?.message || fallbackError;
    } finally {
        busy.value = false;
    }
}

function requestIndexing() {
    return runAction(
        props.storageApi.requestFaceIndexing,
        data => `Queued ${Number(data.queued || 0)} photo(s) for Pixera AI photo indexing (${Number(data.skipped_excluded || 0)} excluded).`,
        'Unable to queue face indexing.',
    );
}

function pauseIndexing() {
    return runAction(
        props.storageApi.pauseFaceIndexing,
        () => 'Gallery face indexing paused.',
        'Unable to pause face indexing.',
    );
}

function resumeIndexing() {
    return runAction(
        props.storageApi.resumeFaceIndexing,
        () => 'Gallery face indexing resumed.',
        'Unable to resume face indexing.',
    );
}

function retryFailed() {
    return runAction(
        props.storageApi.retryFailedFaceIndexing,
        data => `Retried ${Number(data.retried || 0)} confirmed failure(s) (${Number(data.reconciliation_skipped || 0)} ambiguous skipped).`,
        'Unable to retry failed face indexing.',
    );
}

watch(() => [props.canView, props.storageApi, props.galleryId], () => loadStatus(false), { immediate: true });
onUnmounted(stopPolling);
</script>

<template>
    <div v-if="canView && storageApi && galleryId" class="admin-form" aria-label="Face indexing status">
        <p v-if="statusData?.counts && (!statusData.integration_enabled || !statusData.processing_approved || !statusData.face_recognition_enabled || !statusData.biometric_indexing_authorized)" class="gallery-meta-line">
            {{ statusData.counts.total_eligible }} eligible photos · {{ statusData.counts.indexed }} indexed
        </p>
        <div v-if="loading" role="status" class="admin-loading"><LoadingIndicator />Checking face indexing progress…</div>
        <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
        <p v-if="notice" role="status" class="success-callout">{{ notice }}</p>

        <template v-if="statusData && !statusData.integration_enabled">
            <EmptyState title="AI photo indexing inactive" description="Automatic Pixera AI photo indexing remains disabled until enabled and authorized for this gallery." />
        </template>

        <template v-else-if="statusData && !statusData.processing_approved">
            <EmptyState title="Runtime approval required" description="The recognition runtime is not approved for this environment. Indexing stays off until its execution policy is explicitly authorized." />
        </template>

        <template v-else-if="statusData && (!statusData.face_recognition_enabled || !statusData.biometric_indexing_authorized)">
            <EmptyState title="Authorization required" description="Enable Find My Photos and authorize biometric indexing in this gallery’s settings before requesting indexing." />
        </template>

        <template v-else-if="statusData">
            <div class="admin-actions">
                <span class="status-pill">{{ statusLabel }}</span>
                <span>{{ statusData.gallery_indexing_ready ? 'Ready for guest face search' : 'Not yet search-ready' }}</span>
                <span v-if="statusData.indexing_paused && statusData.paused_reason"><small>Pause reason: {{ statusData.paused_reason }}</small></span>
            </div>

            <p v-if="statusData.indexing_in_progress && statusData.search_available && (statusData.counts?.indexed ?? 0) > 0" role="status" class="gallery-meta-line">
                Some photographs are still processing. Guest results include photographs indexed so far.
            </p>

            <p v-if="!statusData.search_available" class="gallery-meta-line">
                Single-face selfie validation is not enabled. Indexing can continue, but guest search stays unavailable.
            </p>

            <div class="table-scroll">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Eligible</th>
                            <th>Pending</th>
                            <th>Processing</th>
                            <th>Indexed</th>
                            <th>No faces</th>
                            <th>Rejected quality</th>
                            <th>Failed</th>
                            <th>Reconciliation</th>
                            <th>Excluded</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>{{ statusData.counts?.total_eligible ?? 0 }}</td>
                            <td>{{ statusData.counts?.pending ?? 0 }}</td>
                            <td>{{ statusData.counts?.processing ?? 0 }}</td>
                            <td>{{ statusData.counts?.indexed ?? 0 }}</td>
                            <td>{{ statusData.counts?.no_faces ?? 0 }}</td>
                            <td>{{ statusData.counts?.rejected_quality ?? 0 }}</td>
                            <td>{{ statusData.counts?.failed ?? 0 }}</td>
                            <td>{{ statusData.counts?.reconciliation_required ?? 0 }}</td>
                            <td>{{ statusData.counts?.excluded ?? 0 }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p v-if="(statusData.counts?.reconciliation_required ?? 0) > 0">
                <small>Items marked for reconciliation stay out of automatic or manual retry until their outcome is verified.</small>
            </p>

            <div v-if="canManage" class="admin-actions">
                <UiButton
                    variant="secondary"
                    :disabled="busy || !statusData.processing_approved || !statusData.biometric_indexing_authorized || !statusData.face_recognition_enabled || statusData.indexing_paused"
                    @click="requestIndexing"
                >
                    Request indexing
                </UiButton>
                <UiButton
                    v-if="!statusData.indexing_paused"
                    variant="secondary"
                    :disabled="busy"
                    @click="pauseIndexing"
                >
                    Pause
                </UiButton>
                <UiButton
                    v-else
                    variant="secondary"
                    :disabled="busy"
                    @click="resumeIndexing"
                >
                    Resume
                </UiButton>
                <UiButton
                    v-if="(statusData.counts?.failed ?? 0) > 0"
                    variant="secondary"
                    :disabled="busy || statusData.indexing_paused"
                    @click="retryFailed"
                >
                    Retry confirmed failures
                </UiButton>
            </div>
        </template>
    </div>
</template>
