<script setup>
import { computed, onUnmounted, reactive, ref } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import { createSearchSessionTracker, formatSearchingLabel, resolveSearchFailureState } from '../searchStatus.js';

const props = defineProps({
    guestApi: { type: Object, required: true },
    galleryId: { type: String, required: true },
    initialAgencyId: { type: String, default: '' },
    initialToken: { type: String, default: '' },
});

const agencyId = ref(props.initialAgencyId);
const accessToken = ref(props.initialToken);
const unlocked = ref(false);
const loading = ref(false);
const searching = ref(false);
const searchElapsedSeconds = ref(0);
const loadingMore = ref(false);
const error = ref('');
const notice = ref('');
const activeMode = ref('personalized'); // 'full' | 'personalized'

const galleryContext = ref(null);
const selectedFile = ref(null);
const selfieFileInput = ref(null);
const selfiePreviewUrl = ref('');
const currentIdempotencyKey = ref('');

const searchMeta = ref(null);
const searchItems = ref([]);
const fullMeta = ref(null);
const fullItems = ref([]);
const thumbUrls = reactive({});
const lastTimingMetrics = ref(null);
const lightboxItem = ref(null);
const lightboxUrl = ref('');
const lightboxLoading = ref(false);

let requestEpoch = 0;
let activeLoadController = null;
let activeThumbController = null;
const searchTracker = createSearchSessionTracker();

function abortActiveWork() {
    requestEpoch += 1;
    searchTracker.invalidateAll();
    for (const controller of [activeLoadController, activeThumbController]) {
        if (controller) {
            controller.abort();
        }
    }
    activeLoadController = null;
    activeThumbController = null;
}

function revokeThumbUrls(prefix = '') {
    for (const key of Object.keys(thumbUrls)) {
        if (prefix && !key.startsWith(prefix)) continue;
        if (thumbUrls[key] && typeof URL !== 'undefined') {
            URL.revokeObjectURL(thumbUrls[key]);
        }
        delete thumbUrls[key];
    }
}

function clearSelfieSelection() {
    selectedFile.value = null;
    currentIdempotencyKey.value = '';
    if (selfieFileInput.value) {
        selfieFileInput.value.value = '';
    }
    if (selfiePreviewUrl.value && typeof URL !== 'undefined') {
        URL.revokeObjectURL(selfiePreviewUrl.value);
    }
    selfiePreviewUrl.value = '';
}

function thumbCacheKey(mode, item, sessionId = '') {
    return mode === 'full'
        ? `full:${item.asset_id}:v${item.asset_version}`
        : `personalized:${sessionId || 'none'}:${item.asset_id}:v${item.asset_version}`;
}

const activeItems = computed(() => (activeMode.value === 'full' ? fullItems.value : searchItems.value));
const activeMeta = computed(() => (activeMode.value === 'full' ? fullMeta.value : searchMeta.value));

async function hydrateThumbnails(items, mode, sessionId = '', epochSnapshot = requestEpoch) {
    if (!props.guestApi || typeof props.guestApi.fetchAuthorizedBlobUrl !== 'function') return null;
    if (mode === 'personalized' && (!galleryContext.value?.consent_active || !sessionId)) return null;

    if (activeThumbController) {
        activeThumbController.abort();
    }
    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    activeThumbController = controller;

    const thumbStart = typeof performance !== 'undefined' ? performance.now() : Date.now();
    let firstThumbMs = null;

    for (const item of items) {
        if (epochSnapshot !== requestEpoch) return null;
        if (mode === 'personalized' && !galleryContext.value?.consent_active) return null;

        const key = thumbCacheKey(mode, item, sessionId);
        if (thumbUrls[key] || item.watermark_required) continue;

        const url = props.guestApi.buildThumbnailUrl(
            props.galleryId,
            item.asset_id,
            agencyId.value.trim(),
            item.asset_version,
            mode === 'full' ? 'full' : 'personalized_selfie',
            'thumb_md',
            mode === 'full' ? '' : sessionId,
        );
        try {
            const blobUrl = await props.guestApi.fetchAuthorizedBlobUrl(url, accessToken.value.trim(), {
                signal: controller?.signal,
            });
            if (epochSnapshot !== requestEpoch || (mode === 'personalized' && !galleryContext.value?.consent_active)) {
                if (blobUrl && typeof URL !== 'undefined') URL.revokeObjectURL(blobUrl);
                return null;
            }
            thumbUrls[key] = blobUrl;
            if (firstThumbMs === null) {
                const nowMs = typeof performance !== 'undefined' ? performance.now() : Date.now();
                firstThumbMs = Math.round((nowMs - thumbStart) * 100) / 100;
            }
        } catch (err) {
            if (err?.code === 'aborted') return null;
            // Skip unavailable preview cleanly without exposing broken links.
        }
    }

    const endMs = typeof performance !== 'undefined' ? performance.now() : Date.now();
    return {
        first_thumbnail_ms: firstThumbMs,
        all_thumbnails_ms: Math.round((endMs - thumbStart) * 100) / 100,
    };
}

async function openGalleryAccess() {
    abortActiveWork();
    const epoch = requestEpoch;
    error.value = '';
    notice.value = '';
    if (!agencyId.value.trim() || !accessToken.value.trim()) {
        error.value = 'Enter both your event agency reference and access token.';
        return;
    }

    loading.value = true;
    activeLoadController = typeof AbortController !== 'undefined' ? new AbortController() : null;
    try {
        const response = await props.guestApi.getContext(props.galleryId, agencyId.value.trim(), accessToken.value.trim(), {
            signal: activeLoadController?.signal,
        });
        if (epoch !== requestEpoch) return;
        galleryContext.value = response.data || null;
        unlocked.value = true;

        if (!galleryContext.value?.personalized_mode_permitted && galleryContext.value?.full_gallery_available) {
            activeMode.value = 'full';
            await loadFullGalleryPage(1, false);
        } else if (galleryContext.value?.latest_session?.search_session_id) {
            await loadSearchPage(galleryContext.value.latest_session.search_session_id, 1, false);
        }
    } catch (failure) {
        if (failure?.code !== 'aborted' && epoch === requestEpoch) {
            error.value = failure?.message || 'Unable to verify gallery access.';
        }
    } finally {
        if (epoch === requestEpoch) {
            loading.value = false;
        }
    }
}

async function switchMode(mode) {
    activeMode.value = mode;
    error.value = '';
    notice.value = '';
    if (mode === 'full' && fullItems.value.length === 0 && galleryContext.value?.full_gallery_available) {
        await loadFullGalleryPage(1, false);
    }
}

async function loadFullGalleryPage(page = 1, append = false) {
    if (activeLoadController) activeLoadController.abort();
    const epoch = requestEpoch;
    activeLoadController = typeof AbortController !== 'undefined' ? new AbortController() : null;

    loading.value = !append;
    loadingMore.value = append;
    error.value = '';
    try {
        const res = await props.guestApi.getFullGallery(props.galleryId, agencyId.value.trim(), accessToken.value.trim(), page, 20, {
            signal: activeLoadController?.signal,
        });
        if (epoch !== requestEpoch) return;
        const pageItems = Array.isArray(res.data) ? res.data : [];
        fullItems.value = append ? [...fullItems.value, ...pageItems] : pageItems;
        fullMeta.value = res.meta || null;
        await hydrateThumbnails(pageItems, 'full', '', epoch);
    } catch (failure) {
        if (failure?.code !== 'aborted' && epoch === requestEpoch) {
            error.value = failure?.message || 'Unable to load Full Gallery.';
        }
    } finally {
        if (epoch === requestEpoch) {
            loading.value = false;
            loadingMore.value = false;
        }
    }
}

async function acceptBiometricConsent() {
    const epoch = requestEpoch;
    loading.value = true;
    error.value = '';
    notice.value = '';
    try {
        await props.guestApi.grantConsent(
            props.galleryId,
            agencyId.value.trim(),
            accessToken.value.trim(),
            galleryContext.value?.consent_version || '',
        );
        if (epoch !== requestEpoch) return;
        galleryContext.value = { ...galleryContext.value, consent_active: true };
        notice.value = 'Biometric search consent recorded. You may capture or upload your selfie.';
    } catch (failure) {
        if (epoch !== requestEpoch) return;
        if (failure?.code === 'consent_version_mismatch') {
            await openGalleryAccess();
        }
        error.value = failure?.message || 'Unable to record biometric consent.';
    } finally {
        if (epoch === requestEpoch) {
            loading.value = false;
        }
    }
}

async function handleWithdrawConsent() {
    abortActiveWork();
    const epoch = requestEpoch;
    loading.value = true;
    searching.value = false;
    error.value = '';
    notice.value = '';
    clearSelfieSelection();
    revokeThumbUrls('personalized:');
    searchItems.value = [];
    searchMeta.value = null;

    try {
        const res = await props.guestApi.withdrawConsent(props.galleryId, agencyId.value.trim(), accessToken.value.trim());
        if (epoch !== requestEpoch) return;
        galleryContext.value = { ...galleryContext.value, consent_active: false, latest_session: null };
        const cleanupVerified = res?.data?.cleanup_verified === true;
        notice.value = cleanupVerified
            ? 'Biometric consent withdrawn. Temporary selfies deleted and personalized access revoked.'
            : 'Biometric consent withdrawn and access revoked. Temporary file cleanup is scheduled for verification.';
        if (galleryContext.value?.full_gallery_available && activeMode.value !== 'full') {
            await loadFullGalleryPage(1, false);
        }
    } catch (failure) {
        if (failure?.code !== 'aborted' && epoch === requestEpoch) {
            error.value = failure?.message || 'Unable to withdraw consent cleanly.';
        }
    } finally {
        if (epoch === requestEpoch) {
            loading.value = false;
        }
    }
}

function handleSelfieFileChange(event) {
    error.value = '';
    notice.value = '';
    const file = event.target?.files?.[0];
    clearSelfieSelection();
    if (!file) return;

    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        error.value = 'Please choose a JPEG, PNG, or WebP selfie photograph.';
        if (event.target) event.target.value = '';
        return;
    }

    const maxBytes = Number(galleryContext.value?.max_selfie_bytes || 10485760);
    if (file.size > maxBytes) {
        error.value = 'Selected selfie exceeds maximum upload size.';
        if (event.target) event.target.value = '';
        return;
    }

    selectedFile.value = file;
    currentIdempotencyKey.value = typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
        ? crypto.randomUUID()
        : `selfie-${Date.now()}`;
    if (typeof URL !== 'undefined') {
        selfiePreviewUrl.value = URL.createObjectURL(file);
    }
}

async function runSelfieSearch() {
    if (!selectedFile.value || searching.value || !galleryContext.value?.consent_active) return;

    const epoch = requestEpoch;
    searching.value = true;
    searchElapsedSeconds.value = 0;
    const searchHandle = searchTracker.begin(elapsed => {
        if (epoch === requestEpoch) {
            searchElapsedSeconds.value = elapsed;
        }
    });
    error.value = '';
    notice.value = '';
    revokeThumbUrls('personalized:');
    const browserStart = typeof performance !== 'undefined' ? performance.now() : Date.now();

    try {
        const response = await props.guestApi.submitSelfieSearch(
            props.galleryId,
            agencyId.value.trim(),
            accessToken.value.trim(),
            selectedFile.value,
            currentIdempotencyKey.value,
            { signal: searchHandle.controller?.signal },
        );
        if (epoch !== requestEpoch || !searchTracker.isCurrent(searchHandle) || !galleryContext.value?.consent_active) return;

        if (response?.httpStatus === 202 || response?.code === 'search_in_progress') {
            notice.value = response?.message || 'Your selfie search is still processing. Keep this selfie and retry shortly without duplicate charges.';
            if (response?.meta?.search_session_id) {
                searchMeta.value = response.meta;
            }
            return;
        }

        const pageItems = Array.isArray(response.data) ? response.data : [];
        searchItems.value = pageItems;
        searchMeta.value = response.meta || null;
        clearSelfieSelection();

        const roundtripEnd = typeof performance !== 'undefined' ? performance.now() : Date.now();
        const roundtripMs = Math.round((roundtripEnd - browserStart) * 100) / 100;
        const backendTotalMs = Number(response?.meta?.timing_metrics?.backend_total_ms ?? response?.meta?.timing_metrics?.total_ms ?? 0);

        const sessionId = String(response?.meta?.search_session_id || '');
        const thumbTiming = await hydrateThumbnails(pageItems, 'personalized', sessionId, epoch);
        if (epoch === requestEpoch && searchTracker.isCurrent(searchHandle)) {
            lastTimingMetrics.value = {
                roundtrip_ms: roundtripMs,
                backend_total_ms: backendTotalMs,
                inferred_network_ms: Math.max(0, Math.round((roundtripMs - backendTotalMs) * 100) / 100),
                ...(response?.meta?.timing_metrics || {}),
                ...(thumbTiming || {}),
            };
        }
    } catch (failure) {
        if (failure?.code === 'aborted' || epoch !== requestEpoch || !searchTracker.isCurrent(searchHandle)) return;
        const guidance = resolveSearchFailureState(failure);
        if (guidance.clearIdempotencyKey) {
            currentIdempotencyKey.value = '';
        }
        error.value = guidance.error;
    } finally {
        searchTracker.finish(searchHandle, () => {
            if (epoch === requestEpoch) {
                searching.value = false;
            }
        });
    }
}

function cancelSelfieSearch() {
    if (!searching.value) return;
    notice.value = searchTracker.cancel();
    searching.value = false;
    error.value = '';
}

async function loadSearchPage(searchSessionId, page = 1, append = false) {
    if (!galleryContext.value?.consent_active || !searchSessionId) return;
    if (activeLoadController) activeLoadController.abort();
    const epoch = requestEpoch;
    activeLoadController = typeof AbortController !== 'undefined' ? new AbortController() : null;

    loadingMore.value = append;
    loading.value = !append;
    error.value = '';
    try {
        const res = await props.guestApi.getSearchPage(
            props.galleryId,
            searchSessionId,
            agencyId.value.trim(),
            accessToken.value.trim(),
            page,
            20,
            { signal: activeLoadController?.signal },
        );
        if (epoch !== requestEpoch || !galleryContext.value?.consent_active) return;
        const pageItems = Array.isArray(res.data) ? res.data : [];
        searchItems.value = append ? [...searchItems.value, ...pageItems] : pageItems;
        searchMeta.value = res.meta || null;
        await hydrateThumbnails(pageItems, 'personalized', String(res?.meta?.search_session_id || searchSessionId), epoch);
    } catch (failure) {
        if (failure?.code !== 'aborted' && epoch === requestEpoch) {
            error.value = failure?.message || 'Unable to load matched photos page.';
        }
    } finally {
        if (epoch === requestEpoch) {
            loading.value = false;
            loadingMore.value = false;
        }
    }
}

async function downloadOriginal(item) {
    if (!item.download_allowed || item.watermark_required) return;
    const mode = activeMode.value === 'full' ? 'full' : 'personalized_selfie';
    const sessionId = mode === 'personalized_selfie' ? String(searchMeta.value?.search_session_id || '') : '';
    const mediaUrl = props.guestApi.buildMediaUrl(
        props.galleryId,
        item.asset_id,
        agencyId.value.trim(),
        item.asset_version,
        mode,
        sessionId,
    );
    try {
        const blobUrl = await props.guestApi.fetchAuthorizedBlobUrl(mediaUrl, accessToken.value.trim());
        const a = document.createElement('a');
        a.href = blobUrl;
        a.download = `pixera-${item.asset_id}.jpg`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(blobUrl);
    } catch (failure) {
        error.value = failure?.message || 'Original download is not permitted.';
    }
}

async function openLightbox(item) {
    lightboxItem.value = item;
    if (lightboxUrl.value && typeof URL !== 'undefined') {
        URL.revokeObjectURL(lightboxUrl.value);
        lightboxUrl.value = '';
    }
    lightboxLoading.value = true;
    const mode = activeMode.value === 'full' ? 'full' : 'personalized_selfie';
    const sessionId = mode === 'personalized_selfie' ? String(searchMeta.value?.search_session_id || '') : '';
    const cacheKey = thumbCacheKey(activeMode.value, item, sessionId);
    try {
        if (typeof props.guestApi?.buildThumbnailUrl === 'function' && typeof props.guestApi?.fetchAuthorizedBlobUrl === 'function') {
            const previewUrl = props.guestApi.buildThumbnailUrl(
                props.galleryId,
                item.asset_id,
                agencyId.value.trim(),
                item.asset_version,
                mode,
                'preview',
                sessionId,
            );
            lightboxUrl.value = await props.guestApi.fetchAuthorizedBlobUrl(previewUrl, accessToken.value.trim());
        } else {
            lightboxUrl.value = thumbUrls[cacheKey] || '';
        }
    } catch {
        lightboxUrl.value = thumbUrls[cacheKey] || '';
    } finally {
        lightboxLoading.value = false;
    }
}

function closeLightbox() {
    lightboxItem.value = null;
    if (lightboxUrl.value && typeof URL !== 'undefined') {
        URL.revokeObjectURL(lightboxUrl.value);
        lightboxUrl.value = '';
    }
}

onUnmounted(() => {
    abortActiveWork();
    clearSelfieSelection();
    closeLightbox();
    revokeThumbUrls();
});
</script>

<template>
    <main class="guest-stage">
        <UiCard>
            <header class="guest-header">
                <h1>{{ galleryContext?.gallery_title || 'Event Gallery Access' }}</h1>
                <span v-if="unlocked" class="status-pill">{{ activeMode === 'full' ? 'Full Gallery' : 'Find My Photos' }}</span>
            </header>

            <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
            <p v-if="notice" role="status" class="success-callout">{{ notice }}</p>

            <section v-if="!unlocked" class="admin-form" aria-label="Gallery access form">
                <p>Enter your gallery access credentials to view photos privately.</p>
                <TextInput id="guest-agency-id" v-model="agencyId" label="Agency reference" placeholder="Agency UUID" />
                <TextInput id="guest-access-token" v-model="accessToken" label="Access token" type="password" placeholder="Guest capability token" />
                <div class="admin-actions">
                    <UiButton :loading="loading" @click="openGalleryAccess">Open gallery</UiButton>
                </div>
            </section>

            <template v-else>
                <nav class="admin-actions" aria-label="Gallery access modes">
                    <UiButton
                        v-if="galleryContext?.personalized_mode_permitted"
                        :variant="activeMode === 'personalized' ? 'primary' : 'secondary'"
                        @click="switchMode('personalized')"
                    >
                        Find My Photos
                    </UiButton>
                    <UiButton
                        v-if="galleryContext?.full_gallery_available"
                        :variant="activeMode === 'full' ? 'primary' : 'secondary'"
                        @click="switchMode('full')"
                    >
                        Full Gallery
                    </UiButton>
                </nav>

                <template v-if="activeMode === 'personalized'">
                    <EmptyState
                        v-if="!galleryContext?.recognition_enabled"
                        title="Selfie search unavailable"
                        description="Personalized face search is currently disabled. Switch to Full Gallery if authorized."
                    />

                    <section v-else-if="!galleryContext?.consent_active" class="admin-form" aria-label="Biometric consent">
                        <h2>Find photos of yourself</h2>
                        <p>Upload or capture a clear photo of your own face to search this event gallery privately.</p>
                        <p><small>Notice: Please upload only a selfie of yourself. Face matching locates event photos and does not perform identity verification or liveness detection. Your temporary selfie is deleted immediately after matching.</small></p>
                        <div class="admin-actions">
                            <UiButton :loading="loading" @click="acceptBiometricConsent">Agree &amp; Continue</UiButton>
                        </div>
                    </section>

                    <template v-else>
                        <section class="admin-form" aria-label="Selfie capture and search">
                            <p v-if="galleryContext?.indexing_in_progress || searchMeta?.indexing_in_progress" role="status">
                                <small>Event indexing is still in progress. Additional matching photos may become available shortly.</small>
                            </p>

                            <EmptyState
                                v-if="!galleryContext?.collection_ready"
                                title="Gallery indexing pending"
                                description="Face search is not yet ready for this event gallery."
                            />

                            <template v-else>
                                <div class="admin-actions">
                                    <label class="button button-secondary">
                                        Take or choose selfie
                                        <input
                                            ref="selfieFileInput"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            class="file-input"
                                            :disabled="searching"
                                            @change="handleSelfieFileChange"
                                        />
                                    </label>
                                    <UiButton v-if="selectedFile" :loading="searching" :disabled="searching" @click="runSelfieSearch">
                                        Search my photos
                                    </UiButton>
                                    <UiButton v-if="searching" variant="secondary" @click="cancelSelfieSearch">
                                        Cancel search
                                    </UiButton>
                                    <UiButton v-if="selectedFile && !searching" variant="secondary" @click="clearSelfieSelection">
                                        Clear selfie
                                    </UiButton>
                                    <UiButton variant="secondary" :disabled="loading || searching" @click="handleWithdrawConsent">
                                        Withdraw consent
                                    </UiButton>
                                </div>

                                <div v-if="selfiePreviewUrl" class="selfie-preview-box">
                                    <img :src="selfiePreviewUrl" alt="Selected selfie preview" class="selfie-preview-img" />
                                </div>

                                <div v-if="searching" role="status" class="admin-loading">
                                    <LoadingIndicator />
                                    <span>{{ formatSearchingLabel(searchElapsedSeconds) }}</span>
                                    <small v-if="searchElapsedSeconds >= 4">This can take several seconds while matching gallery photos.</small>
                                </div>
                            </template>
                        </section>

                        <EmptyState
                            v-if="searchMeta?.status === 'no_face'"
                            title="No face detected in selfie"
                            description="Retake your selfie in even lighting facing the camera."
                        />
                        <EmptyState
                            v-else-if="searchMeta?.status === 'low_quality_selfie'"
                            title="Selfie quality too low"
                            description="Your selfie appeared too blurry, dark, or distant. Try another clear selfie."
                        />
                        <EmptyState
                            v-else-if="searchMeta?.status === 'multi_face'"
                            title="Multiple faces detected"
                            description="Please upload a selfie showing only your own face so we match the right person."
                        />
                        <EmptyState
                            v-else-if="searchMeta?.status === 'no_match' && searchItems.length === 0"
                            title="No matching photographs found"
                            description="Try a different front-facing selfie, or check Full Gallery if permitted."
                        />
                    </template>
                </template>

                <section v-if="activeItems.length > 0" class="guest-grid-section" aria-label="Authorized photographs">
                    <p v-if="activeMeta?.provider_truncated" role="status">
                        <small>Showing top {{ activeMeta.total }} matches returned within recognition result limits.</small>
                    </p>
                    <div class="guest-photo-grid">
                        <article v-for="item in activeItems" :key="item.asset_id + '-v' + item.asset_version" class="guest-photo-tile">
                            <button type="button" class="guest-thumb-frame" @click="openLightbox(item)">
                                <img
                                    v-if="thumbUrls[thumbCacheKey(activeMode, item, activeMeta?.search_session_id || '')]"
                                    :src="thumbUrls[thumbCacheKey(activeMode, item, activeMeta?.search_session_id || '')]"
                                    alt="Matched event photograph"
                                    class="guest-thumb-img"
                                />
                                <span v-else class="guest-thumb-placeholder">
                                    {{ item.watermark_required ? 'Watermarked preview pending' : 'Protected preview' }}
                                </span>
                            </button>
                            <div class="guest-photo-actions">
                                <UiButton variant="secondary" @click="openLightbox(item)">View</UiButton>
                                <UiButton
                                    v-if="item.download_allowed && !item.watermark_required"
                                    variant="secondary"
                                    @click="downloadOriginal(item)"
                                >
                                    Download
                                </UiButton>
                                <span v-else><small>Download restricted</small></span>
                            </div>
                        </article>
                    </div>

                    <div v-if="activeMeta?.has_more" class="admin-actions">
                        <UiButton
                            variant="secondary"
                            :loading="loadingMore"
                            @click="activeMode === 'full' ? loadFullGalleryPage((activeMeta.page || 1) + 1, true) : loadSearchPage(activeMeta.search_session_id, (activeMeta.page || 1) + 1, true)"
                        >
                            Load more
                        </UiButton>
                    </div>
                </section>
            </template>
        </UiCard>

        <div v-if="lightboxItem" class="pixera-lightbox" role="dialog" aria-modal="true" aria-label="Photograph preview">
            <div class="pixera-lightbox-backdrop" @click="closeLightbox" />
            <div class="pixera-lightbox-panel">
                <div class="pixera-lightbox-head">
                    <strong>Event photograph</strong>
                    <div class="admin-actions">
                        <UiButton
                            v-if="lightboxItem.download_allowed && !lightboxItem.watermark_required"
                            variant="secondary"
                            @click="downloadOriginal(lightboxItem)"
                        >
                            Download original
                        </UiButton>
                        <UiButton variant="secondary" @click="closeLightbox">Close</UiButton>
                    </div>
                </div>
                <div class="pixera-lightbox-body">
                    <LoadingIndicator v-if="lightboxLoading && !lightboxUrl" />
                    <img v-if="lightboxUrl" :src="lightboxUrl" alt="Event photograph preview" class="pixera-lightbox-img" />
                </div>
            </div>
        </div>
    </main>
</template>

<style scoped>
.guest-stage {
    max-width: 960px;
    margin: 24px auto;
    padding: 0 16px;
}

.guest-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.selfie-preview-box {
    margin: 12px 0;
}

.selfie-preview-img {
    width: 112px;
    height: 112px;
    object-fit: cover;
    border: 1px solid var(--border-strong);
    border-radius: 6px;
}

.guest-grid-section {
    margin-top: 20px;
}

.guest-photo-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 14px;
    margin: 14px 0;
}

.guest-photo-tile {
    border: 1px solid var(--border);
    background: var(--surface);
    padding: 8px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.guest-thumb-frame {
    aspect-ratio: 4 / 3;
    background: var(--disabled-background);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.guest-thumb-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.guest-thumb-placeholder {
    font-size: 12px;
    color: var(--muted);
    padding: 8px;
    text-align: center;
}

.guest-photo-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
}
</style>
