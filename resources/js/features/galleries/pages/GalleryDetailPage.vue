<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import FinancialEventPicker from '../../payments/components/FinancialEventPicker.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import FaceIndexingProgressCard from '../../administration/components/FaceIndexingProgressCard.vue';
import GoogleDriveSettingsCard from '../../administration/components/GoogleDriveSettingsCard.vue';
import LocalPhotoUpload from '../components/LocalPhotoUpload.vue';
import ShareGalleryModal from '../components/ShareGalleryModal.vue';
import {
    formatGalleryDate,
    formatIndexingStatusLabel,
    formatShareModeLabel,
} from '../utils.js';

const props = defineProps({
    api: Object,
    agency: Object,
    eventLinksEnabled: Boolean,
    galleryApi: { type: Object, required: true },
    storageApi: { type: Object, default: null },
    galleryId: { type: String, required: true },
    capabilities: { type: Array, default: () => [] },
});

const emit = defineEmits(['navigate', 'expired']);

const loading = ref(true);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const activeTab = ref('photos');
const shareModalOpen = ref(false);
const lifecycleOpen = ref(false);
const eventLinksEnabledForActor = computed(() => props.eventLinksEnabled && props.capabilities.includes('projects.view'));

const gallery = ref(null);
const grants = ref([]);
const assets = ref([]);
const assetsMeta = ref(null);
const assetPage = ref(1);

const settingsForm = reactive({
    title: '',
    event_id: '',
    event_date: '',
    full_gallery_enabled: true,
    face_recognition_enabled: true,
    biometric_indexing_authorized: false,
    download_allowed_default: true,
    expires_at: '',
});

const assetBlobUrls = reactive({});
const lightboxIndex = ref(-1);
const lightboxUrl = ref('');
const lightboxLoading = ref(false);

let assetAbort = null;
let loadTicket = 0;

const canView = computed(() => props.capabilities.includes('agency.settings.view'));
const canManage = computed(() => props.capabilities.includes('agency.settings.update'));

const tabs = [
    { id: 'photos', label: 'Photos' },
    { id: 'ai', label: 'AI Search' },
    { id: 'sharing', label: 'Sharing' },
    { id: 'settings', label: 'Settings' },
];

const lightboxItem = computed(() => (
    lightboxIndex.value >= 0 && lightboxIndex.value < assets.value.length
        ? assets.value[lightboxIndex.value]
        : null
));

const coverUrl = computed(() => {
    const coverId = gallery.value?.cover?.asset_id;
    return coverId ? (assetBlobUrls[coverId] || '') : '';
});

const activeGrantsCount = computed(() => grants.value.filter(g => g.status === 'active').length);

const aiMetrics = computed(() => {
    const fi = gallery.value?.face_indexing || {};
    const eligible = Number(fi.eligible_photos ?? 0);
    const processed = Number(fi.processed_photos ?? 0);
    const indexed = Number(fi.indexed_photos ?? 0);
    const remaining = Number(fi.remaining_photos ?? 0);
    const pct = eligible > 0 ? Math.min(100, Math.round((processed / eligible) * 100)) : 0;

    return {
        status: fi.human_status || formatIndexingStatusLabel(fi.status),
        eligible,
        processed,
        indexed,
        remaining,
        pct,
    };
});

function toDatetimeLocal(isoString) {
    if (!isoString) return '';
    const parsed = new Date(isoString);
    if (Number.isNaN(parsed.getTime())) return '';
    const offset = parsed.getTimezoneOffset();
    const local = new Date(parsed.getTime() - offset * 60000);
    return local.toISOString().slice(0, 16);
}

function revokeAssetBlobs() {
    for (const key of Object.keys(assetBlobUrls)) {
        URL.revokeObjectURL(assetBlobUrls[key]);
        delete assetBlobUrls[key];
    }
    if (lightboxUrl.value) {
        URL.revokeObjectURL(lightboxUrl.value);
        lightboxUrl.value = '';
    }
}

function abortAssetFetch() {
    if (assetAbort) {
        assetAbort.abort();
        assetAbort = null;
    }
}

async function hydrateAssetThumbnails(items, ticket, signal) {
    for (const item of items) {
        if (!item?.thumbnail_url || assetBlobUrls[item.asset_id]) {
            continue;
        }
        try {
            const url = await props.galleryApi.fetchThumbnailBlobUrl(item.thumbnail_url, { signal });
            if (ticket !== loadTicket) {
                URL.revokeObjectURL(url);
                return;
            }
            assetBlobUrls[item.asset_id] = url;
        } catch {
            // Skip aborted or unavailable thumbnail without breaking grid layout.
        }
    }
}

async function loadDetail() {
    const ticket = ++loadTicket;
    abortAssetFetch();
    assetAbort = new AbortController();
    loading.value = true;
    error.value = '';
    revokeAssetBlobs();

    try {
        const [detailRes, assetsRes] = await Promise.all([
            props.galleryApi.getGallery(props.galleryId),
            activeTab.value === 'photos'
                ? props.galleryApi.listAssets(props.galleryId, { page: assetPage.value, per_page: 24 })
                : Promise.resolve({data: [], meta: null}),
        ]);
        if (ticket !== loadTicket) return;

        const data = detailRes.data;
        gallery.value = data;
        grants.value = data?.grants || [];
        settingsForm.title = data?.title || '';
        settingsForm.event_id = data?.event_id || '';
        settingsForm.event_date = data?.event_date || '';
        settingsForm.full_gallery_enabled = Boolean(data?.full_gallery_enabled);
        settingsForm.face_recognition_enabled = Boolean(data?.face_recognition_enabled);
        settingsForm.biometric_indexing_authorized = Boolean(data?.biometric_indexing_authorized);
        settingsForm.download_allowed_default = Boolean(data?.download_allowed_default);
        settingsForm.expires_at = toDatetimeLocal(data?.expires_at);

        assets.value = assetsRes.data || [];
        assetsMeta.value = assetsRes.meta || null;
        void hydrateAssetThumbnails(assets.value, ticket, assetAbort.signal);
    } catch (failure) {
        if (ticket !== loadTicket) return;
        error.value = failure?.message || 'Unable to load gallery workspace.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        if (ticket === loadTicket) {
            loading.value = false;
        }
    }
}

async function saveSettings() {
    if (!canManage.value || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        await props.galleryApi.updateGallery(props.galleryId, {
            title: settingsForm.title.trim(),
            ...(eventLinksEnabledForActor.value ? {event_id: settingsForm.event_id || null} : {}),
            event_date: settingsForm.event_date || null,
            full_gallery_enabled: Boolean(settingsForm.full_gallery_enabled),
            face_recognition_enabled: Boolean(settingsForm.face_recognition_enabled),
            biometric_indexing_authorized: Boolean(settingsForm.biometric_indexing_authorized),
            download_allowed_default: Boolean(settingsForm.download_allowed_default),
            expires_at: settingsForm.expires_at ? new Date(settingsForm.expires_at).toISOString() : null,
        });
        notice.value = 'Gallery settings updated.';
        await loadDetail();
    } catch (failure) {
        error.value = failure?.message || 'Unable to save gallery settings.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function changeLifecycle() {
    if (busy.value || !gallery.value) return;
    busy.value = true;
    error.value = '';
    try {
        const restore = gallery.value.status === 'archived';
        await props.galleryApi.changeLifecycle(props.galleryId, {action: restore ? 'restore' : 'archive', expected_generation: gallery.value.lifecycle_generation});
        lifecycleOpen.value = false;
        notice.value = restore ? 'Gallery restored as a draft. Previous guest links remain revoked.' : 'Gallery archived. Previous guest links are revoked.';
        await loadDetail();
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}

async function togglePublication() {
    if (!canManage.value || !gallery.value || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        if (gallery.value.status === 'published') {
            await props.galleryApi.unpublishGallery(props.galleryId);
            notice.value = 'Gallery moved back to Draft.';
        } else {
            await props.galleryApi.publishGallery(props.galleryId);
            notice.value = 'Gallery published. Active share links can now be opened by guests.';
        }
        await loadDetail();
    } catch (failure) {
        error.value = failure?.message || 'Unable to change gallery status.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function handleRevokeGrant(grantId) {
    if (!canManage.value || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        await props.galleryApi.revokeGrant(props.galleryId, grantId);
        notice.value = 'Share link revoked immediately.';
        await loadDetail();
    } catch (failure) {
        error.value = failure?.message || 'Unable to revoke share link.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function openLightboxAt(index) {
    if (index < 0 || index >= assets.value.length) return;
    lightboxIndex.value = index;
    const item = assets.value[index];
    if (lightboxUrl.value) {
        URL.revokeObjectURL(lightboxUrl.value);
        lightboxUrl.value = '';
    }
    lightboxLoading.value = true;
    try {
        const previewPath = `/api/v1/galleries/${encodeURIComponent(props.galleryId)}/assets/${encodeURIComponent(item.asset_id)}/thumbnail?version=${item.asset_version}&variant=preview`;
        lightboxUrl.value = await props.galleryApi.fetchThumbnailBlobUrl(previewPath);
    } catch {
        lightboxUrl.value = assetBlobUrls[item.asset_id] || '';
    } finally {
        lightboxLoading.value = false;
    }
}

function stepLightbox(delta) {
    if (assets.value.length === 0) return;
    const nextIndex = (lightboxIndex.value + delta + assets.value.length) % assets.value.length;
    void openLightboxAt(nextIndex);
}

function closeLightbox() {
    lightboxIndex.value = -1;
    if (lightboxUrl.value) {
        URL.revokeObjectURL(lightboxUrl.value);
        lightboxUrl.value = '';
    }
}

function handleKeydown(event) {
    if (lightboxIndex.value < 0) return;
    if (event.key === 'Escape') closeLightbox();
    else if (event.key === 'ArrowRight') stepLightbox(1);
    else if (event.key === 'ArrowLeft') stepLightbox(-1);
}

function assetStatusLabel(item) {
    if (item.biometric_excluded) return 'Excluded';
    switch (item.index_status) {
        case 'indexed': return `${item.indexed_face_count} ${item.indexed_face_count === 1 ? 'face' : 'faces'}`;
        case 'no_faces': return 'No faces';
        case 'pending': return 'Queued';
        case 'processing': return 'Processing';
        case 'failed': return 'Failed';
        case 'reconciliation_required': return 'Review';
        default: return 'Pending';
    }
}

watch(activeTab, tab => {
    if (tab === 'photos') void loadDetail();
});

watch(() => [props.galleryId, assetPage.value], () => {
    void loadDetail();
}, { immediate: true });

if (typeof window !== 'undefined') {
    window.addEventListener('keydown', handleKeydown);
}

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleKeydown);
    }
    loadTicket++;
    abortAssetFetch();
    revokeAssetBlobs();
});
</script>

<template>
    <ConfirmDialog :open="lifecycleOpen" :working="busy" :message="gallery?.status === 'archived' ? 'Restore this gallery as a draft? Previous guest links will stay revoked.' : 'Archive this gallery and revoke its guest links? Photographs and history will be preserved.'" @cancel="lifecycleOpen = false" @confirm="changeLifecycle" />
    <div class="gallery-stack">
        <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
        <p v-if="notice" role="status" class="success-callout">{{ notice }}</p>

        <UiCard v-if="loading && !gallery">
            <div class="admin-loading" role="status">
                <LoadingIndicator />
                <span>Loading gallery workspace…</span>
            </div>
        </UiCard>

        <template v-else-if="gallery">
            <UiCard>
                <div class="gallery-workspace-header">
                    <div class="gallery-workspace-identity">
                        <button type="button" class="link-button" @click="emit('navigate', '/galleries')">
                            ← All galleries
                        </button>
                        <div class="gallery-workspace-title-block">
                            <img v-if="coverUrl" :src="coverUrl" :alt="gallery.title" class="gallery-workspace-thumb" />
                            <div>
                                <div class="gallery-title-row">
                                    <h2>{{ gallery.title }}</h2>
                                    <span class="status-pill">{{ gallery.status }}</span>
                                    <span class="status-pill">{{ aiMetrics.status }}</span>
                                </div>
                                <p class="gallery-subtitle">
                                    <span v-if="gallery.event_date">{{ formatGalleryDate(gallery.event_date) }} · </span>
                                    {{ gallery.photo_count }} {{ gallery.photo_count === 1 ? 'photo' : 'photos' }} ·
                                    {{ gallery.google_drive_connected ? 'Google Drive connected' : 'Studio storage' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="admin-actions">
                        <UiButton v-if="canManage && gallery.local_uploads_enabled" variant="secondary" :disabled="busy" @click="lifecycleOpen = true">{{ gallery.status === 'archived' ? 'Restore gallery' : 'Archive gallery' }}</UiButton>
                        <UiButton v-if="gallery.status !== 'archived'" variant="secondary" @click="shareModalOpen = true">
                            Share gallery
                        </UiButton>
                        <UiButton v-if="canManage && gallery.status !== 'archived'" :loading="busy" @click="togglePublication">
                            {{ gallery.status === 'published' ? 'Unpublish' : 'Publish gallery' }}
                        </UiButton>
                    </div>
                </div>

                <nav class="pixera-tabs" role="tablist" aria-label="Gallery workspace sections">
                    <button
                        v-for="tab in tabs"
                        :key="tab.id"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.id"
                        :class="['pixera-tab', { 'is-active': activeTab === tab.id }]"
                        @click="activeTab = tab.id"
                    >
                        <span>{{ tab.label }}</span>
                        <span v-if="tab.id === 'photos'" class="pixera-tab-count">{{ gallery.photo_count }}</span>
                        <span v-else-if="tab.id === 'sharing' && activeGrantsCount > 0" class="pixera-tab-count">{{ activeGrantsCount }}</span>
                    </button>
                </nav>
            </UiCard>

            <!-- TAB 1: PHOTOS -->
            <template v-if="activeTab === 'photos'">
                <UiCard>
                    <div class="gallery-toolbar">
                        <div>
                            <h3>Event photographs</h3>
                            <p class="gallery-subtitle">Click any photograph to open high-resolution preview with keyboard navigation.</p>
                        </div>
                        <div class="admin-actions"><span class="status-pill">{{ gallery.google_drive_connected ? 'Google Drive connected' : 'Connect Drive below' }}</span></div>
                    </div>

                    <LocalPhotoUpload v-if="canManage && gallery.local_uploads_enabled && gallery.status !== 'archived'" :gallery-api="galleryApi" :gallery-id="galleryId" :agency-id="agency?.id" @uploaded="loadDetail"/>
                    <EmptyState
                        v-if="assets.length === 0"
                        title="No photographs in this gallery yet"
                        :description="gallery.local_uploads_enabled?'Add private photographs above or use your connected Drive workflow.':'Connect Google Drive in Studio Settings or import staged photographs to populate this event gallery.'"
                    >
                        <UiButton variant="secondary" @click="emit('navigate', '/settings/google-drive')">
                            Go to Drive &amp; Studio settings
                        </UiButton>
                    </EmptyState>

                    <template v-else>
                        <div class="studio-photo-grid">
                            <article v-for="(item, idx) in assets" :key="item.asset_id + '-v' + item.asset_version" class="studio-photo-tile">
                                <button type="button" class="studio-photo-frame" @click="openLightboxAt(idx)">
                                    <img
                                        v-if="assetBlobUrls[item.asset_id]"
                                        :src="assetBlobUrls[item.asset_id]"
                                        :alt="item.original_filename"
                                        loading="lazy"
                                        class="studio-photo-img"
                                    />
                                    <span v-else class="guest-thumb-placeholder">Loading preview…</span>
                                </button>
                                <div class="gallery-asset-meta">
                                    <span class="gallery-filename" :title="item.original_filename">{{ item.original_filename }}</span>
                                    <span class="status-pill">{{ assetStatusLabel(item) }}</span>
                                </div>
                            </article>
                        </div>

                        <ListPagination
                            v-if="assetsMeta && assetsMeta.last_page > 1"
                            :meta="assetsMeta"
                            @page="assetPage = $event"
                        />
                    </template>
                </UiCard>
                <GoogleDriveSettingsCard
                    v-if="storageApi"
                    :storage-api="storageApi"
                    :can-view="canView"
                    :can-manage="canManage"
                    :gallery-id="galleryId"
                />
            </template>

            <!-- TAB 2: AI SEARCH -->
            <template v-else-if="activeTab === 'ai'">
                <UiCard>
                    <div class="gallery-toolbar">
                        <div>
                            <h3>AI Selfie Search Readiness</h3>
                            <p class="gallery-subtitle">Guests use a quick selfie to retrieve only photographs containing their face.</p>
                        </div>
                        <span class="status-pill">{{ aiMetrics.status }}</span>
                    </div>

                    <div class="ai-metric-grid">
                        <div class="ai-metric-card">
                            <span class="ai-metric-label">Eligible photos</span>
                            <strong class="ai-metric-value">{{ aiMetrics.eligible }}</strong>
                        </div>
                        <div class="ai-metric-card">
                            <span class="ai-metric-label">Processed</span>
                            <strong class="ai-metric-value">{{ aiMetrics.processed }}</strong>
                        </div>
                        <div class="ai-metric-card">
                            <span class="ai-metric-label">Photos with faces</span>
                            <strong class="ai-metric-value">{{ aiMetrics.indexed }}</strong>
                        </div>
                        <div class="ai-metric-card">
                            <span class="ai-metric-label">Remaining in queue</span>
                            <strong class="ai-metric-value">{{ aiMetrics.remaining }}</strong>
                        </div>
                    </div>

                    <div class="ai-progress-wrap">
                        <div class="ai-progress-labels">
                            <span>Indexing completion</span>
                            <span>{{ aiMetrics.pct }}%</span>
                        </div>
                        <div class="ai-progress-track">
                            <div class="ai-progress-fill" :style="{ width: aiMetrics.pct + '%' }" />
                        </div>
                    </div>

                    <div class="gallery-subpanel">
                        <FaceIndexingProgressCard
                            :storage-api="storageApi"
                            :can-view="canView"
                            :can-manage="canManage"
                            :gallery-id="galleryId"
                        />
                    </div>
                </UiCard>
            </template>

            <!-- TAB 3: SHARING -->
            <template v-else-if="activeTab === 'sharing'">
                <UiCard>
                    <div class="gallery-toolbar">
                        <div>
                            <h3>Client &amp; Guest Sharing</h3>
                            <p class="gallery-subtitle">
                                Share one clean link or downloadable QR code. Guests open the gallery immediately without typing tokens or studio IDs.
                            </p>
                        </div>
                        <UiButton @click="shareModalOpen = true">
                            {{ activeGrantsCount > 0 ? 'Create or rotate link & QR' : 'Create share link & QR' }}
                        </UiButton>
                    </div>

                    <div class="gallery-subpanel">
                        <EmptyState
                            v-if="grants.length === 0"
                            title="No share links created yet"
                            description="Generate a share link and QR code for wedding or event guests."
                        />

                        <div v-else class="gallery-grant-list">
                            <div v-for="grant in grants" :key="grant.id" class="gallery-grant-row">
                                <div>
                                    <strong>{{ formatShareModeLabel(grant.allowed_mode) }}</strong>
                                    <p class="gallery-meta-line">
                                        Downloads: {{ grant.download_allowed ? 'Allowed' : 'Disabled' }}
                                        <span v-if="grant.expires_at"> · Expires {{ formatGalleryDate(grant.expires_at) }}</span>
                                        <span v-if="grant.last_used_at"> · Last opened {{ formatGalleryDate(grant.last_used_at) }}</span>
                                    </p>
                                </div>
                                <div class="admin-actions">
                                    <span class="status-pill">{{ grant.status }}</span>
                                    <UiButton
                                        v-if="canManage && grant.status === 'active'"
                                        variant="secondary"
                                        :disabled="busy"
                                        @click="handleRevokeGrant(grant.id)"
                                    >
                                        Revoke
                                    </UiButton>
                                </div>
                            </div>
                        </div>
                    </div>
                </UiCard>
            </template>

            <!-- TAB 4: SETTINGS -->
            <template v-else-if="activeTab === 'settings'">
                <UiCard>
                    <form class="admin-form" @submit.prevent="saveSettings">
                        <FinancialEventPicker v-if="canManage && eventLinksEnabledForActor && gallery.status !== 'archived'" :api="api" :agency="agency" operational v-model="settingsForm.event_id" />
                        <h3>Gallery settings &amp; permissions</h3>
                        <div class="gallery-form-grid">
                            <TextInput
                                id="detail-gallery-title"
                                v-model="settingsForm.title"
                                label="Gallery title"
                                :disabled="!canManage"
                            />
                            <TextInput
                                id="detail-gallery-event-date"
                                v-model="settingsForm.event_date"
                                label="Event date"
                                type="date"
                                :disabled="!canManage"
                            />
                            <TextInput
                                id="detail-gallery-expires"
                                v-model="settingsForm.expires_at"
                                label="Expires at"
                                type="datetime-local"
                                :disabled="!canManage"
                            />
                        </div>

                        <fieldset class="pixera-toggle-group">
                            <legend>Access &amp; download behavior</legend>
                            <label class="pixera-switch-row">
                                <span>
                                    <strong>Full gallery browsing</strong>
                                    <small>Allow guests to browse the entire published album.</small>
                                </span>
                                <input v-model="settingsForm.full_gallery_enabled" type="checkbox" :disabled="!canManage" />
                            </label>
                            <label class="pixera-switch-row">
                                <span>
                                    <strong>AI selfie search (Find My Photos)</strong>
                                    <small>Allow guests to locate their photos using a selfie scan.</small>
                                </span>
                                <input v-model="settingsForm.face_recognition_enabled" type="checkbox" :disabled="!canManage" />
                            </label>
                            <label class="pixera-switch-row">
                                <span>
                                    <strong>Authorize studio biometric indexing</strong>
                                    <small>Grants SightRadar indexing permission for this gallery.</small>
                                </span>
                                <input v-model="settingsForm.biometric_indexing_authorized" type="checkbox" :disabled="!canManage" />
                            </label>
                            <label class="pixera-switch-row">
                                <span>
                                    <strong>Original downloads enabled by default</strong>
                                    <small>Newly created share links inherit this download setting.</small>
                                </span>
                                <input v-model="settingsForm.download_allowed_default" type="checkbox" :disabled="!canManage" />
                            </label>
                        </fieldset>

                        <div v-if="canManage" class="admin-actions">
                            <UiButton type="submit" :loading="busy">Save changes</UiButton>
                        </div>
                    </form>
                </UiCard>
            </template>
        </template>

        <ShareGalleryModal
            :open="shareModalOpen"
            :gallery-api="galleryApi"
            :gallery="gallery"
            :can-manage="canManage"
            :cover-url="coverUrl"
            @close="shareModalOpen = false"
            @updated="loadDetail"
            @expired="emit('expired')"
        />

        <div
            v-if="lightboxItem"
            class="pixera-lightbox"
            role="dialog"
            aria-modal="true"
            :aria-label="lightboxItem.original_filename"
        >
            <div class="pixera-lightbox-backdrop" @click="closeLightbox" />
            <div class="pixera-lightbox-panel">
                <div class="pixera-lightbox-head">
                    <div>
                        <strong>{{ lightboxItem.original_filename }}</strong>
                        <p class="gallery-meta-line">{{ lightboxIndex + 1 }} of {{ assets.length }} · {{ assetStatusLabel(lightboxItem) }}</p>
                    </div>
                    <div class="admin-actions">
                        <UiButton variant="secondary" :disabled="assets.length < 2" @click="stepLightbox(-1)">Prev</UiButton>
                        <UiButton variant="secondary" :disabled="assets.length < 2" @click="stepLightbox(1)">Next</UiButton>
                        <UiButton variant="secondary" @click="closeLightbox">Close</UiButton>
                    </div>
                </div>
                <div class="pixera-lightbox-body">
                    <LoadingIndicator v-if="lightboxLoading && !lightboxUrl" />
                    <img v-if="lightboxUrl" :src="lightboxUrl" :alt="lightboxItem.original_filename" class="pixera-lightbox-img" />
                </div>
            </div>
        </div>
    </div>
</template>
