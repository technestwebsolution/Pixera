<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import { createSearchSessionTracker, formatSearchingLabel, resolveSearchFailureState } from '../searchStatus.js';
import { formatGalleryDate } from '../../galleries/utils.js';

const props = defineProps({
    guestApi: { type: Object, required: true },
    shareReference: { type: String, default: '' },
    initialShareCredential: { type: String, default: '' },
    galleryId: { type: String, default: '' },
    initialAgencyId: { type: String, default: '' },
    initialToken: { type: String, default: '' },
});

const isShareRoute = computed(() => Boolean(props.shareReference));
const agencyId = ref(props.initialAgencyId);
const accessToken = ref(props.initialToken);

const unlocked = ref(false);
const erasure = ref(null);
const confirmErasure = ref(false);
const shareUnavailable = ref('');
const loading = ref(Boolean(props.shareReference));
const searching = ref(false);
const searchElapsedSeconds = ref(0);
const loadingMore = ref(false);
const error = ref('');
const notice = ref('');
const activeMode = ref('full'); // 'personalized' | 'full'

const galleryContext = ref(null);
const coverBlobUrl = ref('');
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
const lightboxIndex = ref(-1);
const lightboxUrl = ref('');
const lightboxLoading = ref(false);

let requestEpoch = 0;
let activeLoadController = null;
let activeThumbController = null;
const searchTracker = createSearchSessionTracker();

const activeItems = computed(() => (activeMode.value === 'full' ? fullItems.value : searchItems.value));
const activeMeta = computed(() => (activeMode.value === 'full' ? fullMeta.value : searchMeta.value));
const lightboxItem = computed(() => (
    lightboxIndex.value >= 0 && lightboxIndex.value < activeItems.value.length
        ? activeItems.value[lightboxIndex.value]
        : null
));

function abortActiveWork() {
    requestEpoch += 1;
    if (activeLoadController) {
        activeLoadController.abort();
        activeLoadController = null;
    }
    if (activeThumbController) {
        activeThumbController.abort();
        activeThumbController = null;
    }
    searchTracker.invalidateAll();
}

function revokeThumbUrls(prefix = '') {
    if (typeof URL === 'undefined' || typeof URL.revokeObjectURL !== 'function') return;
    for (const key of Object.keys(thumbUrls)) {
        if (!prefix || key.startsWith(prefix)) {
            URL.revokeObjectURL(thumbUrls[key]);
            delete thumbUrls[key];
        }
    }
}

function revokeLightboxUrl() {
    if (lightboxUrl.value && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
        URL.revokeObjectURL(lightboxUrl.value);
    }
    lightboxUrl.value = '';
}

function clearSelfieSelection() {
    if (selfiePreviewUrl.value && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
        URL.revokeObjectURL(selfiePreviewUrl.value);
    }
    selfiePreviewUrl.value = '';
    selectedFile.value = null;
    currentIdempotencyKey.value = '';
    if (selfieFileInput.value) {
        selfieFileInput.value.value = '';
    }
}

function thumbCacheKey(mode, item, sessionId = '') {
    return `${mode}:${sessionId}:${item.asset_id}:v${item.asset_version}`;
}

function resolvedThumbnailUrl(item, mode, variant = 'thumb_md', sessionId = '') {
    const modeParam = mode === 'full' ? 'full' : 'personalized_selfie';
    if (isShareRoute.value) {
        return props.guestApi.buildShareThumbnailUrl(
            props.shareReference,
            item.asset_id,
            item.asset_version,
            modeParam,
            variant,
            mode === 'full' ? '' : sessionId,
        );
    }
    return props.guestApi.buildThumbnailUrl(
        props.galleryId,
        item.asset_id,
        agencyId.value.trim(),
        item.asset_version,
        modeParam,
        variant,
        mode === 'full' ? '' : sessionId,
    );
}

function resolvedMediaUrl(item, mode, sessionId = '') {
    const modeParam = mode === 'full' ? 'full' : 'personalized_selfie';
    if (isShareRoute.value) {
        return props.guestApi.buildShareMediaUrl(
            props.shareReference,
            item.asset_id,
            item.asset_version,
            modeParam,
            mode === 'full' ? '' : sessionId,
            true,
        );
    }
    return props.guestApi.buildMediaUrl(
        props.galleryId,
        item.asset_id,
        agencyId.value.trim(),
        item.asset_version,
        modeParam,
        mode === 'full' ? '' : sessionId,
    );
}

async function fetchMediaBlob(url, options = {}) {
    const token = isShareRoute.value ? '' : accessToken.value.trim();
    return props.guestApi.fetchAuthorizedBlobUrl(url, token, options);
}

async function hydrateCoverHero(epochSnapshot) {
    const coverUrl = galleryContext.value?.cover_thumbnail_url;
    if (!coverUrl || coverBlobUrl.value) return;
    try {
        const blobUrl = await fetchMediaBlob(coverUrl);
        if (epochSnapshot !== requestEpoch) {
            if (blobUrl && typeof URL !== 'undefined') URL.revokeObjectURL(blobUrl);
            return;
        }
        coverBlobUrl.value = blobUrl;
    } catch {
        // Keep monochrome header fallback when cover is unavailable.
    }
}

async function hydrateThumbnails(items, mode, sessionId = '', epochSnapshot = requestEpoch) {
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

        const url = resolvedThumbnailUrl(item, mode, 'thumb_md', sessionId);
        try {
            const blobUrl = await fetchMediaBlob(url, { signal: controller?.signal });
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
        }
    }

    const endMs = typeof performance !== 'undefined' ? performance.now() : Date.now();
    return {
        first_thumbnail_ms: firstThumbMs,
        all_thumbnails_ms: Math.round((endMs - thumbStart) * 100) / 100,
    };
}

async function initializeUnlockedGallery(contextData, epoch) {
    galleryContext.value = contextData;
    unlocked.value = true;
    shareUnavailable.value = '';
    void hydrateCoverHero(epoch);

    if (contextData?.latest_session?.search_session_id && contextData?.consent_active) {
        activeMode.value = 'personalized';
        await loadSearchPage(contextData.latest_session.search_session_id, 1, false);
        return;
    }

    if (contextData?.full_gallery_available) {
        activeMode.value = 'full';
        await loadFullGalleryPage(1, false);
        return;
    }

    if (contextData?.personalized_mode_permitted) {
        activeMode.value = 'personalized';
    }
}

async function openShareGallery() {
    abortActiveWork();
    const epoch = requestEpoch;
    loading.value = true;
    shareUnavailable.value = '';
    error.value = '';
    notice.value = '';
    activeLoadController = typeof AbortController !== 'undefined' ? new AbortController() : null;

    try {
        const response = props.initialShareCredential
            ? await props.guestApi.redeemShareSession(props.shareReference, props.initialShareCredential, {
                signal: activeLoadController?.signal,
            })
            : await props.guestApi.getShareSession(props.shareReference, {
                signal: activeLoadController?.signal,
            });
        if (epoch !== requestEpoch) return;
        if (response.data?.erasure) {
            erasure.value = response.data.erasure;
            return;
        }
        await initializeUnlockedGallery(response.data || null, epoch);
    } catch (failure) {
        if (failure?.code === 'aborted' || epoch !== requestEpoch) return;
        shareUnavailable.value = failure?.message || 'This gallery link is no longer available. Please contact your photographer.';
    } finally {
        if (epoch === requestEpoch) {
            loading.value = false;
        }
    }
}

async function openLegacyGalleryAccess() {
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
        await initializeUnlockedGallery(response.data || null, epoch);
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
        const res = isShareRoute.value
            ? await props.guestApi.getShareFullGallery(props.shareReference, page, 24, { signal: activeLoadController?.signal })
            : await props.guestApi.getFullGallery(props.galleryId, agencyId.value.trim(), accessToken.value.trim(), page, 24, {
                signal: activeLoadController?.signal,
            });
        if (epoch !== requestEpoch) return;
        const pageItems = Array.isArray(res.data) ? res.data : [];
        fullItems.value = append ? [...fullItems.value, ...pageItems] : pageItems;
        fullMeta.value = res.meta || null;
        await hydrateThumbnails(pageItems, 'full', '', epoch);
    } catch (failure) {
        if (failure?.code !== 'aborted' && epoch === requestEpoch) {
            if (isShareRoute.value && failure?.status === 403) {
                shareUnavailable.value = failure.message;
                unlocked.value = false;
            } else {
                error.value = failure?.message || 'Unable to load Full Gallery.';
            }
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
        if (isShareRoute.value) {
            await props.guestApi.grantShareConsent(props.shareReference, galleryContext.value?.consent_version || '');
        } else {
            await props.guestApi.grantConsent(
                props.galleryId,
                agencyId.value.trim(),
                accessToken.value.trim(),
                galleryContext.value?.consent_version || '',
            );
        }
        if (epoch !== requestEpoch) return;
        galleryContext.value = { ...galleryContext.value, consent_active: true };
        notice.value = 'Ready to search — upload or capture a clear selfie below.';
    } catch (failure) {
        if (epoch !== requestEpoch) return;
        if (failure?.code === 'consent_version_mismatch') {
            if (isShareRoute.value) await openShareGallery();
            else await openLegacyGalleryAccess();
        }
        error.value = failure?.message || 'Unable to confirm consent.';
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
        const res = isShareRoute.value
            ? await props.guestApi.withdrawShareConsent(props.shareReference)
            : await props.guestApi.withdrawConsent(props.galleryId, agencyId.value.trim(), accessToken.value.trim());
        if (epoch !== requestEpoch) return;
        galleryContext.value = { ...galleryContext.value, consent_active: false, latest_session: null };
        const cleanupVerified = res?.data?.cleanup_verified === true;
        notice.value = cleanupVerified
            ? 'Consent withdrawn. Your temporary selfie has been permanently deleted.'
            : 'Consent withdrawn. Temporary file cleanup is scheduled.';
        if (galleryContext.value?.full_gallery_available) {
            activeMode.value = 'full';
            if (fullItems.value.length === 0) {
                await loadFullGalleryPage(1, false);
            }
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

async function updateErasure() {
    if (loading.value || (!erasure.value && !confirmErasure.value)) return;
    abortActiveWork();
    loading.value = true;
    error.value = '';
    try {
        const response = erasure.value
            ? await props.guestApi.getShareErasureStatus(props.shareReference)
            : await props.guestApi.requestShareErasure(props.shareReference);
        if (!response.data?.erasure?.access_revoked) throw new Error();
        erasure.value = response.data.erasure;
        unlocked.value = false;
        galleryContext.value = null;
        fullItems.value = [];
        searchItems.value = [];
        closeLightbox();
        if (coverBlobUrl.value) URL.revokeObjectURL(coverBlobUrl.value);
        coverBlobUrl.value = '';
        revokeThumbUrls();
        clearSelfieSelection();
    } catch {
        error.value = 'Could not confirm erasure status. Refresh this page or contact your photographer.';
    } finally {
        loading.value = false;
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
        const response = isShareRoute.value
            ? await props.guestApi.submitShareSelfieSearch(
                props.shareReference,
                selectedFile.value,
                currentIdempotencyKey.value,
                { signal: searchHandle.controller?.signal },
            )
            : await props.guestApi.submitSelfieSearch(
                props.galleryId,
                agencyId.value.trim(),
                accessToken.value.trim(),
                selectedFile.value,
                currentIdempotencyKey.value,
                { signal: searchHandle.controller?.signal },
            );
        if (epoch !== requestEpoch || !searchTracker.isCurrent(searchHandle) || !galleryContext.value?.consent_active) return;

        if (response?.httpStatus === 202 || response?.code === 'search_in_progress') {
            notice.value = response?.message || 'Your selfie search is still processing. Retry shortly without duplicate charges.';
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
        const sessionId = String(response?.meta?.search_session_id || '');
        const thumbTiming = await hydrateThumbnails(pageItems, 'personalized', sessionId, epoch);
        if (epoch === requestEpoch && searchTracker.isCurrent(searchHandle)) {
            lastTimingMetrics.value = {
                roundtrip_ms: roundtripMs,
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
        const res = isShareRoute.value
            ? await props.guestApi.getShareSearchPage(props.shareReference, searchSessionId, page, 24, {
                signal: activeLoadController?.signal,
            })
            : await props.guestApi.getSearchPage(
                props.galleryId,
                searchSessionId,
                agencyId.value.trim(),
                accessToken.value.trim(),
                page,
                24,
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

async function openLightboxAt(index) {
    if (index < 0 || index >= activeItems.value.length) return;
    const item = activeItems.value[index];
    if (item.watermark_required) {
        error.value = 'Watermarked preview rendering is not yet enabled.';
        return;
    }

    lightboxIndex.value = index;
    revokeLightboxUrl();
    lightboxLoading.value = true;
    error.value = '';

    const sessionId = activeMode.value === 'full' ? '' : (activeMeta.value?.search_session_id || '');
    const previewUrl = resolvedThumbnailUrl(item, activeMode.value, 'preview', sessionId);
    try {
        lightboxUrl.value = await fetchMediaBlob(previewUrl);
    } catch (failure) {
        if (failure?.code !== 'aborted') {
            error.value = failure?.message || 'Unable to load full preview.';
            closeLightbox();
        }
    } finally {
        lightboxLoading.value = false;
    }
}

function stepLightbox(delta) {
    if (activeItems.value.length === 0) return;
    const nextIdx = (lightboxIndex.value + delta + activeItems.value.length) % activeItems.value.length;
    void openLightboxAt(nextIdx);
}

function closeLightbox() {
    lightboxIndex.value = -1;
    revokeLightboxUrl();
}

async function downloadOriginal(item) {
    if (!item?.download_allowed) return;
    const sessionId = activeMode.value === 'full' ? '' : (activeMeta.value?.search_session_id || '');
    const mediaUrl = resolvedMediaUrl(item, activeMode.value, sessionId);

    try {
        const blobUrl = await fetchMediaBlob(mediaUrl);
        if (typeof document !== 'undefined') {
            const link = document.createElement('a');
            link.href = blobUrl;
            link.download = `pixera-photo-${item.asset_id}.jpg`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(blobUrl), 2500);
        }
    } catch (failure) {
        error.value = failure?.message || 'Unable to download authorized photograph.';
    }
}

function handleKeydown(event) {
    if (lightboxIndex.value < 0) return;
    if (event.key === 'Escape') closeLightbox();
    else if (event.key === 'ArrowRight') stepLightbox(1);
    else if (event.key === 'ArrowLeft') stepLightbox(-1);
}

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('keydown', handleKeydown);
    }
    if (isShareRoute.value) {
        void openShareGallery();
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleKeydown);
    }
    abortActiveWork();
    revokeThumbUrls();
    revokeLightboxUrl();
    if (coverBlobUrl.value && typeof URL !== 'undefined') {
        URL.revokeObjectURL(coverBlobUrl.value);
    }
    clearSelfieSelection();
});
</script>

<template>
    <main class="guest-shell">
        <header class="guest-topbar">
            <div class="guest-brand">
                <span class="guest-brand-mark" aria-hidden="true">P</span>
                <div>
                    <strong class="guest-studio-name">{{ galleryContext?.studio_name || 'Pixera Gallery' }}</strong>
                    <span class="guest-brand-tag">Private event delivery</span>
                </div>
            </div>
            <span v-if="unlocked" class="status-pill">
                {{ galleryContext?.download_allowed ? 'Downloads enabled' : 'View only' }}
            </span>
        </header>

        <!-- Loading / Redeeming Link -->
        <UiCard v-if="erasure">
            <div class="admin-form" role="status">
                <h1>Biometric erasure requested</h1>
                <p>Consent withdrawn. This link no longer opens photos.</p>
                <p>{{ erasure.selfies_removed ? 'Temporary selfies removed.' : 'Temporary selfie removal pending.' }}</p>
                <p>{{ erasure.verified ? 'Biometric erasure verified.' : 'Provider deletion remains unverified. Shared photos are preserved.' }}</p>
                <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
                <UiButton variant="secondary" :disabled="loading" @click="updateErasure">Refresh status</UiButton>
            </div>
        </UiCard>
        <UiCard v-else-if="isShareRoute && !unlocked && !shareUnavailable">
            <div class="guest-center-state" role="status">
                <LoadingIndicator />
                <p>Opening your event gallery…</p>
            </div>
        </UiCard>

        <!-- Unavailable / Revoked / Expired Share Link -->
        <UiCard v-else-if="shareUnavailable">
            <EmptyState
                title="Gallery link unavailable"
                :description="shareUnavailable"
            />
        </UiCard>

        <!-- Legacy UUID manual entry only for /gallery/{uuid} links -->
        <UiCard v-else-if="!unlocked && !isShareRoute">
            <div class="admin-form">
                <h1>Access Event Gallery</h1>
                <p class="gallery-subtitle">
                    Enter the agency reference and access credential shared by your photographer.
                </p>
                <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
                <TextInput
                    id="guest-agency-id"
                    v-model="agencyId"
                    label="Agency reference"
                    placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                />
                <TextInput
                    id="guest-access-token"
                    v-model="accessToken"
                    label="Guest capability access token"
                    type="password"
                    placeholder="Enter access credential"
                />
                <div class="admin-actions">
                    <UiButton :loading="loading" @click="openLegacyGalleryAccess">Open gallery</UiButton>
                </div>
            </div>
        </UiCard>

        <!-- Unlocked Kwikpic-Style Guest Gallery Experience -->
        <template v-else-if="unlocked">
            <section class="guest-hero-card">
                <img v-if="coverBlobUrl" :src="coverBlobUrl" :alt="galleryContext?.gallery_title || 'Event cover'" class="guest-hero-cover" />
                <div class="guest-hero-body">
                    <h1>{{ galleryContext?.gallery_title || 'Event Gallery' }}</h1>
                    <p class="guest-hero-meta">
                        <span v-if="galleryContext?.event_date">{{ formatGalleryDate(galleryContext.event_date) }} · </span>
                        <span v-if="galleryContext?.full_gallery_available">{{ galleryContext.photo_count }} photos · </span>
                        <span>{{ galleryContext?.studio_name || 'Pixera Studio' }}</span>
                    </p>

                    <div class="guest-mode-pills" role="tablist" aria-label="Gallery view modes">
                        <button
                            v-if="galleryContext?.personalized_mode_permitted"
                            type="button"
                            role="tab"
                            :aria-selected="activeMode === 'personalized'"
                            :class="['guest-pill', { 'is-active': activeMode === 'personalized' }]"
                            @click="switchMode('personalized')"
                        >
                            {{ galleryContext?.recognition_enabled ? 'Find My Photos' : 'Privacy' }}
                        </button>
                        <button
                            v-if="galleryContext?.full_gallery_available"
                            type="button"
                            role="tab"
                            :aria-selected="activeMode === 'full'"
                            :class="['guest-pill', { 'is-active': activeMode === 'full' }]"
                            @click="switchMode('full')"
                        >
                            Full Gallery ({{ galleryContext.photo_count }})
                        </button>
                    </div>
                    <p v-if="!galleryContext?.recognition_enabled" class="gallery-meta-line">Find My Photos is disabled for this Pixera runtime.</p>
                    <p v-else-if="!galleryContext?.gallery_biometric_authorized" class="gallery-meta-line">Find My Photos is not authorized for this gallery.</p>
                    <p v-else-if="!galleryContext?.processing_approved" class="gallery-meta-line">Find My Photos is unavailable because this runtime has no active processing approval.</p>
                    <p v-else-if="galleryContext?.personalized_mode_permitted && !galleryContext?.search_available"
                        class="gallery-meta-line">Single-face selfie validation is not enabled, so guest search is unavailable.</p>
                    <p v-else-if="galleryContext?.full_gallery_available && galleryContext?.personalized_mode_permitted && !galleryContext?.collection_ready"
                        class="gallery-meta-line">Find My Photos is still being prepared.</p>
                </div>
            </section>

            <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
            <p v-if="notice" role="status" class="success-callout">{{ notice }}</p>

            <!-- FIND MY PHOTOS TAB -->
            <template v-if="activeMode === 'personalized'">
                <UiCard>
                    <div v-if="!galleryContext?.recognition_enabled" class="admin-form">
                        <EmptyState
                            title="AI selfie search is disabled"
                            description="Selfie face search is turned off for this gallery. Use Full Gallery if permitted."
                        >
                            <UiButton v-if="galleryContext?.full_gallery_available" @click="switchMode('full')">
                                Browse Full Gallery
                            </UiButton>
                        </EmptyState>
                    </div>

                    <div v-else-if="!galleryContext?.gallery_biometric_authorized" class="admin-form">
                        <EmptyState
                            title="Authorization required"
                            description="Find My Photos has not been authorized for this gallery. Contact the photographer or use Full Gallery if available."
                        >
                            <UiButton v-if="galleryContext?.full_gallery_available" @click="switchMode('full')">
                                Browse Full Gallery
                            </UiButton>
                        </EmptyState>
                    </div>

                    <div v-else-if="!galleryContext?.processing_approved" class="admin-form">
                        <EmptyState
                            title="Find My Photos is unavailable"
                            description="This Pixera runtime is not approved to process guest selfies. Use Full Gallery if permitted."
                        >
                            <UiButton v-if="galleryContext?.full_gallery_available" @click="switchMode('full')">
                                Browse Full Gallery
                            </UiButton>
                        </EmptyState>
                    </div>

                    <div v-else-if="!galleryContext?.search_available" class="admin-form">
                        <EmptyState
                            title="Single-face validation is unavailable"
                            description="Guest search requires an enabled, budgeted selfie validation step before provider search. Use Full Gallery if permitted."
                        >
                            <UiButton v-if="galleryContext?.full_gallery_available" @click="switchMode('full')">
                                Browse Full Gallery
                            </UiButton>
                        </EmptyState>
                    </div>

                    <div v-else-if="!galleryContext?.collection_ready" class="admin-form">
                        <EmptyState
                            :title="galleryContext?.indexing_in_progress ? 'Preparing AI face search…' : 'AI face search not yet ready'"
                            description="No searchable face index is ready yet, or reconciliation needs attention. Please browse the Full Gallery or check back shortly."
                        >
                            <UiButton v-if="galleryContext?.full_gallery_available" @click="switchMode('full')">
                                Browse Full Gallery
                            </UiButton>
                        </EmptyState>
                    </div>

                    <div v-else-if="!galleryContext?.consent_active" class="guest-step-card">
                        <h2>Consent to selfie search</h2>
                        <p class="gallery-subtitle">
                            Upload or capture a clear selfie so Pixera can privately find the photographs you appear in.
                            Use an image with only you in frame. Multi-person selfies are rejected before matching.
                            Pixera stores the selfie temporarily and tracks its cleanup after the search.
                        </p>
                        <div class="admin-actions">
                            <UiButton :loading="loading" @click="acceptBiometricConsent">I agree &amp; continue</UiButton>
                            <UiButton
                                v-if="galleryContext?.full_gallery_available"
                                variant="secondary"
                                @click="switchMode('full')"
                            >
                                Browse Full Gallery instead
                            </UiButton>
                        </div>
                    </div>

                    <div v-else class="guest-step-card">
                        <p v-if="galleryContext?.indexing_in_progress" role="status" class="gallery-meta-line">
                            Some photographs are still processing. Search results include photographs indexed so far.
                        </p>
                        <div class="gallery-toolbar">
                            <div>
                                <h2>Upload a selfie to find your photos</h2>
                                <p class="gallery-subtitle">Use a clear, well-lit, front-facing photo with only you in frame (JPEG, PNG, or WebP).</p>
                            </div>
                        </div>

                        <div class="guest-upload-zone">
                            <label for="guest-selfie-upload" class="guest-upload-label">
                                <strong>{{ selectedFile ? selectedFile.name : 'Choose a selfie' }}</strong>
                                <span>{{ selectedFile ? 'Ready to search — click Search My Photos below' : 'Tap to select JPEG, PNG, or WebP' }}</span>
                            </label>
                            <input
                                id="guest-selfie-upload"
                                ref="selfieFileInput"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="guest-file-input"
                                @change="handleSelfieFileChange"
                            />
                            <label for="guest-selfie-camera" class="guest-upload-label sm:hidden">Use camera</label>
                            <input id="guest-selfie-camera" type="file" accept="image/*" capture="user" class="guest-file-input sm:hidden"
                                @change="handleSelfieFileChange" />
                        </div>

                        <div v-if="selfiePreviewUrl" class="guest-selfie-preview-row">
                            <img :src="selfiePreviewUrl" alt="Selected selfie preview" class="selfie-preview-img" />
                            <div class="admin-actions">
                                <UiButton :loading="searching" @click="runSelfieSearch">Search My Photos</UiButton>
                                <UiButton variant="secondary" :disabled="searching" @click="clearSelfieSelection">Change selfie</UiButton>
                            </div>
                        </div>

                        <div v-if="searching" class="admin-loading" role="status">
                            <LoadingIndicator />
                            <span>{{ formatSearchingLabel(searchElapsedSeconds) }}</span>
                            <UiButton variant="secondary" @click="cancelSelfieSearch">Cancel</UiButton>
                        </div>

                        <div v-if="searchMeta?.indexing_in_progress" role="status" class="gallery-meta-line">
                            Additional event photos are still finishing indexing; refresh later for updated results.
                        </div>

                        <EmptyState
                            v-if="searchMeta?.status === 'no_face'"
                            title="No face detected"
                            description="Choose a clear selfie with one visible face."
                        />

                        <EmptyState
                            v-else-if="searchMeta?.status === 'low_quality_selfie'"
                            title="Selfie needs a clearer face"
                            description="Try a brighter, front-facing selfie with your full face visible."
                        />

                        <EmptyState
                            v-else-if="searchMeta?.status === 'multi_face'"
                            title="Use a selfie with one person"
                            description="More than one face was detected. Choose or capture a selfie that shows only you."
                        />

                        <EmptyState
                            v-else-if="searchMeta?.status === 'no_match' && searchItems.length === 0"
                            title="No matching photos found"
                            description="Try a brighter front-facing selfie without sunglasses, or browse the Full Gallery."
                        >
                            <UiButton v-if="galleryContext?.full_gallery_available" variant="secondary" @click="switchMode('full')">
                                Browse Full Gallery
                            </UiButton>
                        </EmptyState>

                        <div class="guest-consent-footer">
                            <button type="button" class="link-button" :disabled="loading || searching" @click="handleWithdrawConsent">
                                Withdraw biometric consent &amp; clear selfie history
                            </button>
                        </div>
                    </div>
                    <div v-if="isShareRoute && galleryContext?.personalized_mode_permitted" class="guest-consent-footer">
                        <template v-if="confirmErasure">
                            <p>This ends access through this link and removes temporary selfies. Shared photos stay in the gallery. Provider deletion requires separate verification.</p>
                            <UiButton variant="secondary" :disabled="loading" @click="updateErasure">Confirm erasure request</UiButton>
                            <UiButton variant="secondary" :disabled="loading" @click="confirmErasure = false">Cancel</UiButton>
                        </template>
                        <button v-else class="link-button" type="button" :disabled="loading" @click="confirmErasure = true">
                            Request biometric erasure
                        </button>
                    </div>
                </UiCard>
            </template>

            <!-- PHOTO GRID SECTION -->
            <UiCard v-if="activeMode === 'full' || searchItems.length > 0">
                <div class="gallery-toolbar">
                    <h3>
                        {{ activeMode === 'full' ? 'Event photographs' : `Your matched photos (${activeMeta?.total ?? searchItems.length})` }}
                    </h3>
                    <UiButton
                        v-if="activeMode === 'full' && galleryContext?.personalized_mode_permitted"
                        variant="secondary"
                        @click="switchMode('personalized')"
                    >
                        Find My Photos
                    </UiButton>
                </div>

                <div v-if="loading && activeItems.length === 0" class="guest-center-state" role="status">
                    <LoadingIndicator />
                    <p>Loading photographs…</p>
                </div>

                <EmptyState
                    v-else-if="activeItems.length === 0"
                    title="No photographs published yet"
                    description="Check back soon as the studio finishes uploading this collection."
                />

                <template v-else>
                    <p v-if="activeMeta?.provider_truncated" role="status" class="gallery-meta-line">
                        Showing top {{ activeMeta.total }} matching photographs.
                    </p>
                    <div class="guest-photo-grid">
                        <article v-for="(item, idx) in activeItems" :key="item.asset_id + '-v' + item.asset_version" class="guest-photo-tile">
                            <button type="button" class="guest-thumb-frame" @click="openLightboxAt(idx)">
                                <img
                                    v-if="thumbUrls[thumbCacheKey(activeMode, item, activeMeta?.search_session_id || '')]"
                                    :src="thumbUrls[thumbCacheKey(activeMode, item, activeMeta?.search_session_id || '')]"
                                    alt="Event photograph"
                                    loading="lazy"
                                    class="guest-thumb-img"
                                />
                                <span v-else class="guest-thumb-placeholder">
                                    {{ item.watermark_required ? 'Preview restricted' : 'Loading photo…' }}
                                </span>
                            </button>
                            <div class="guest-photo-actions">
                                <button type="button" class="link-button" @click="openLightboxAt(idx)">Preview</button>
                                <UiButton
                                    v-if="item.download_allowed && !item.watermark_required"
                                    variant="secondary"
                                    @click="downloadOriginal(item)"
                                >
                                    Download
                                </UiButton>
                                <span v-else class="gallery-meta-line">View only</span>
                            </div>
                        </article>
                    </div>

                    <div v-if="activeMeta?.has_more" class="guest-load-more">
                        <UiButton
                            variant="secondary"
                            :loading="loadingMore"
                            @click="activeMode === 'full' ? loadFullGalleryPage((activeMeta.page || 1) + 1, true) : loadSearchPage(activeMeta.search_session_id, (activeMeta.page || 1) + 1, true)"
                        >
                            Load more photos
                        </UiButton>
                    </div>
                </template>
            </UiCard>
        </template>

        <!-- LIGHTBOX WITH PREV / NEXT & DOWNLOAD -->
        <div v-if="lightboxItem" class="pixera-lightbox" role="dialog" aria-modal="true" aria-label="Photograph preview">
            <div class="pixera-lightbox-backdrop" @click="closeLightbox" />
            <div class="pixera-lightbox-panel">
                <div class="pixera-lightbox-head">
                    <div>
                        <strong>{{ galleryContext?.gallery_title || 'Event photograph' }}</strong>
                        <p class="gallery-meta-line">{{ lightboxIndex + 1 }} of {{ activeItems.length }}</p>
                    </div>
                    <div class="admin-actions">
                        <UiButton variant="secondary" :disabled="activeItems.length < 2" @click="stepLightbox(-1)">Prev</UiButton>
                        <UiButton variant="secondary" :disabled="activeItems.length < 2" @click="stepLightbox(1)">Next</UiButton>
                        <UiButton
                            v-if="lightboxItem.download_allowed && !lightboxItem.watermark_required"
                            variant="primary"
                            @click="downloadOriginal(lightboxItem)"
                        >
                            Download original
                        </UiButton>
                        <UiButton variant="secondary" @click="closeLightbox">Close</UiButton>
                    </div>
                </div>
                <div class="pixera-lightbox-body">
                    <LoadingIndicator v-if="lightboxLoading && !lightboxUrl" />
                    <img v-if="lightboxUrl" :src="lightboxUrl" alt="Full event photograph preview" class="pixera-lightbox-img" />
                </div>
            </div>
        </div>
    </main>
</template>
