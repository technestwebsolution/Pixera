<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import FinancialEventPicker from '../../payments/components/FinancialEventPicker.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiPageLink from '../../../components/ui/UiPageLink.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import FaceIndexingProgressCard from '../../administration/components/FaceIndexingProgressCard.vue';
import GoogleDriveSettingsCard from '../../administration/components/GoogleDriveSettingsCard.vue';
import GalleryThemePanel from '../components/GalleryThemePanel.vue';
import LocalPhotoUpload from '../components/LocalPhotoUpload.vue';
import ShareGalleryModal from '../components/ShareGalleryModal.vue';
import {
    copyShareUrlToClipboard,
    forgetShareLink,
    forgetShareLinksForGrants,
    formatGalleryDate,
    formatShareModeLabel,
    getRememberedShareUrl,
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
const settingsErrors = ref({});
const notice = ref('');
const activeTab = ref('photos');
const searchOpen = ref(false);
const searchField = ref(null);
const searchButton = ref(null);
const photoQuery = ref('');
const compactGrid = ref(false);
const driveCard = ref(null);
const shareModalOpen = ref(false);
const lifecycleOpen = ref(false);
const eventLinksEnabledForActor = computed(() => props.eventLinksEnabled && props.capabilities.includes('projects.view'));

const gallery = ref(null);
const grants = ref([]);
const assets = ref([]);
const assetsMeta = ref(null);
const assetPage = ref(1);
const filteredAssets = computed(() => {
    const query = photoQuery.value.trim().toLowerCase();
    return query ? assets.value.filter(item => item.original_filename?.toLowerCase().includes(query)) : assets.value;
});
const lightboxPhotos = computed(() => filteredAssets.value.filter(isVisiblePhoto));

const settingsForm = reactive({
    title: '',
    event_id: '',
    event_date: '',
    full_gallery_enabled: true,
    face_recognition_enabled: true,
    download_allowed_default: true,
});

const assetBlobUrls = reactive({});
const thumbnailFailures = reactive({});
const lightboxItem = ref(null);
const lightboxDialog = ref(null);
const lightboxIndex = computed(() => lightboxPhotos.value.findIndex(asset => asset.asset_id === lightboxItem.value?.asset_id));
let previewRequest;
let refreshTimer;
let openingPhoto;
const lightboxUrl = ref('');
const lightboxLoading = ref(false);

let assetAbort = null;
let loadTicket = 0;

const canView = computed(() => props.capabilities.includes('agency.settings.view'));
const canManage = computed(() => props.capabilities.includes('agency.settings.update'));
const canChangeSettings = computed(() => canManage.value && gallery.value?.status !== 'archived');
const canLockGallery = computed(() => Boolean(gallery.value?.can_lock) && gallery.value?.status !== 'archived');
const hasDriveCard = computed(() => Boolean(props.storageApi && gallery.value && (gallery.value.drive_originals_required || !gallery.value.local_uploads_enabled)));

const tabs = [
    { id: 'photos', label: 'Photos' },
    { id: 'ai', label: 'AI Search' },
    { id: 'sharing', label: 'Sharing' },
    { id: 'theme', label: 'Gallery Theme' },
    { id: 'settings', label: 'Settings' },
];

function selectTabWithKeyboard(event) {
    const current = tabs.findIndex(tab => tab.id === activeTab.value);
    let index;
    switch (event.key) {
        case 'ArrowRight': index = (current + 1) % tabs.length; break;
        case 'ArrowLeft': index = (current + tabs.length - 1) % tabs.length; break;
        case 'Home': index = 0; break;
        case 'End': index = tabs.length - 1; break;
        default: return;
    }
    event.preventDefault();
    activeTab.value = tabs[index].id;
    event.currentTarget.querySelectorAll('[role="tab"]')[index]?.focus();
}

async function toggleSearch() {
    searchOpen.value = !searchOpen.value;
    if (!searchOpen.value) photoQuery.value = '';
    await nextTick();
    (searchOpen.value ? searchField.value : searchButton.value)?.focus();
}

const copiedGrantId = ref('');
const coverUrl = computed(() => assetBlobUrls[gallery.value?.cover?.thumbnail_url] || '');

const activeGrantsCount = computed(() => grants.value.filter(g => g.status === 'active').length);

function removeUnusedImages(keep = new Set()) {
    for (const key of Object.keys(assetBlobUrls)) {
        if (keep.has(key)) continue;
        URL.revokeObjectURL(assetBlobUrls[key]);
        delete assetBlobUrls[key];
    }
    for (const key of Object.keys(thumbnailFailures)) {
        if (!keep.has(key)) delete thumbnailFailures[key];
    }
}

async function fetchThumbnail(path, signal) {
    if (!path || assetBlobUrls[path]) return;
    delete thumbnailFailures[path];
    try {
        const url = await props.galleryApi.fetchThumbnailBlobUrl(path, { signal });
        if (signal.aborted) URL.revokeObjectURL(url);
        else if (assetBlobUrls[path]) URL.revokeObjectURL(url);
        else assetBlobUrls[path] = url;
    } catch {
        if (!signal.aborted) thumbnailFailures[path] = true;
    }
}

async function hydrateAssetThumbnails(items, cover, signal) {
    const paths = [...new Set([cover?.thumbnail_url, ...items.filter(isVisiblePhoto).map(item => item.thumbnail_url)].filter(Boolean))];
    removeUnusedImages(new Set(paths));
    let next = 0;
    await Promise.all(Array.from({ length: Math.min(4, paths.length) }, async () => {
        while (!signal.aborted && next < paths.length) await fetchThumbnail(paths[next++], signal);
    }));
}

function isVisiblePhoto(item) {
    return !['unavailable', 'deleted'].includes(item.publication_status);
}

function applySettings(data) {
    settingsForm.title = data?.title || '';
    settingsForm.event_id = data?.event_id || '';
    settingsForm.event_date = data?.event_date || '';
    settingsForm.full_gallery_enabled = Boolean(data?.full_gallery_enabled);
    settingsForm.face_recognition_enabled = Boolean(data?.face_recognition_enabled);
    settingsForm.download_allowed_default = Boolean(data?.download_allowed_default);
}

async function loadDetail({ refreshSettings = !gallery.value, photosOnly = false } = {}) {
    const ticket = ++loadTicket;
    assetAbort?.abort();
    const { signal } = (assetAbort = new AbortController());
    loading.value = true;
    error.value = '';
    const galleryId = props.galleryId;
    const includeAssets = activeTab.value === 'photos';
    try {
        const [detailRes, assetsRes] = await Promise.all([
            photosOnly ? null : props.galleryApi.getGallery(galleryId, { signal }),
            includeAssets ? props.galleryApi.listAssets(galleryId, { page: assetPage.value, per_page: 24 }, { signal }) : null,
        ]);
        if (ticket !== loadTicket || signal.aborted) return;

        if (detailRes) {
            gallery.value = detailRes.data;
            grants.value = detailRes.data?.grants || [];
            forgetShareLinksForGrants(grants.value);
            if (refreshSettings) applySettings(detailRes.data);
        }
        if (assetsRes) {
            if (assetPage.value > assetsRes.meta?.last_page) {
                assetPage.value = assetsRes.meta.last_page;
                return;
            }
            assets.value = assetsRes.data || [];
            assetsMeta.value = assetsRes.meta || null;
            if (lightboxItem.value) {
                const current = lightboxPhotos.value.find(item => item.asset_id === lightboxItem.value.asset_id);
                if (!current) closeLightbox();
                else if (current.asset_version !== lightboxItem.value.asset_version) void openLightbox(current);
            }
        }
        void hydrateAssetThumbnails(assets.value, (shareModalOpen.value || activeTab.value === 'theme') ? gallery.value?.cover : null, signal);
    } catch (failure) {
        if (ticket !== loadTicket || signal.aborted) return;
        error.value = failure?.message || 'Unable to load gallery workspace.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        if (ticket === loadTicket) loading.value = false;
    }
}

function schedulePhotoRefresh() {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(() => void loadDetail(), 300);
}

async function saveSettings() {
    if (!canChangeSettings.value || busy.value) return;
    settingsErrors.value = {};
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
            biometric_indexing_authorized: Boolean(settingsForm.face_recognition_enabled),
            download_allowed_default: Boolean(settingsForm.download_allowed_default),
        });
        notice.value = 'Gallery settings updated.';
        await loadDetail({ refreshSettings: true });
    } catch (failure) {
        settingsErrors.value = failure?.fields || {};
        error.value = failure?.message || 'Unable to save gallery settings.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function saveTheme(theme) {
    if (!canChangeSettings.value || busy.value) return;
    settingsErrors.value = {};
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        await props.galleryApi.updateGallery(props.galleryId, { theme });
        notice.value = 'Gallery theme updated.';
        await loadDetail({ refreshSettings: false });
    } catch (failure) {
        settingsErrors.value = failure?.fields || {};
        error.value = failure?.message || 'Unable to save gallery theme.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function toggleLock() {
    if (!canLockGallery.value || !gallery.value || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        const nextLocked = !gallery.value.is_locked;
        if (nextLocked) {
            await props.galleryApi.lockGallery(props.galleryId);
            notice.value = 'Gallery locked. Only agency admins/owners can access it until unlocked.';
        } else {
            await props.galleryApi.unlockGallery(props.galleryId);
            notice.value = 'Gallery unlocked.';
        }
        await loadDetail({ refreshSettings: false });
    } catch (failure) {
        error.value = failure?.message || 'Unable to update gallery lock state.';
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
        forgetShareLink(grantId);
        notice.value = 'Share link revoked immediately.';
        await loadDetail();
    } catch (failure) {
        error.value = failure?.message || 'Unable to revoke share link.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function copyGrantLink(grant) {
    if (!grant?.id || grant.status !== 'active') return;
    const url = getRememberedShareUrl(grant.id);
    if (!url) {
        error.value = 'This link’s private key is only shown in the session it was created. Open Create or rotate link & QR to create a fresh copyable link.';
        return;
    }
    error.value = '';
    if (await copyShareUrlToClipboard(url)) {
        copiedGrantId.value = grant.id;
        setTimeout(() => {
            if (copiedGrantId.value === grant.id) copiedGrantId.value = '';
        }, 2400);
    } else {
        error.value = 'Clipboard copy unavailable here; open Share to copy the link directly.';
    }
}

async function openLightbox(item, opener = null) {
    if (!item || !isVisiblePhoto(item)) return;
    if (opener) openingPhoto = opener;
    lightboxItem.value = item;
    previewRequest?.abort();
    const request = new AbortController();
    previewRequest = request;
    if (lightboxUrl.value) URL.revokeObjectURL(lightboxUrl.value);
    lightboxUrl.value = '';
    lightboxLoading.value = true;
    await nextTick();
    if (request.signal.aborted) return;
    if (!lightboxDialog.value.open) lightboxDialog.value.showModal();
    try {
        const path = '/api/v1/galleries/' + encodeURIComponent(props.galleryId) + '/assets/' + encodeURIComponent(item.asset_id)
            + '/thumbnail?version=' + item.asset_version + '&variant=preview';
        const url = await props.galleryApi.fetchThumbnailBlobUrl(path, { signal: request.signal });
        if (request.signal.aborted) URL.revokeObjectURL(url);
        else lightboxUrl.value = url;
    } catch {
        // The visible grid thumbnail remains available as a fallback.
    } finally {
        if (previewRequest === request) lightboxLoading.value = false;
    }
}

function stepLightbox(delta) {
    const count = lightboxPhotos.value.length;
    if (count < 2) return;
    const index = (lightboxIndex.value + delta + count) % count;
    void openLightbox(lightboxPhotos.value[index]);
}

function closeLightbox() {
    previewRequest?.abort();
    if (lightboxUrl.value) URL.revokeObjectURL(lightboxUrl.value);
    lightboxUrl.value = '';
    lightboxItem.value = null;
    lightboxLoading.value = false;
    lightboxDialog.value?.close();
    openingPhoto?.focus();
    openingPhoto = null;
}

function handleKeydown(event) {
    if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
    event.preventDefault();
    stepLightbox(event.key === 'ArrowRight' ? 1 : -1);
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
    if (tab === 'photos') void loadDetail({ photosOnly: true });
    else if (tab === 'theme' && assetAbort && gallery.value?.cover?.thumbnail_url) void fetchThumbnail(gallery.value.cover.thumbnail_url, assetAbort.signal);
});
watch(assetPage, () => void loadDetail({ photosOnly: true }));
watch(shareModalOpen, open => {
    if (open && assetAbort) void fetchThumbnail(gallery.value?.cover?.thumbnail_url, assetAbort.signal);
});
void loadDetail();

onBeforeUnmount(() => {
    clearTimeout(refreshTimer);
    loadTicket++;
    assetAbort?.abort();
    closeLightbox();
    removeUnusedImages();
});

</script>

<template>
    <ConfirmDialog :open="lifecycleOpen" :working="busy" :message="gallery?.status === 'archived' ? 'Restore this gallery as a draft? Previous guest links will stay revoked.' : 'Archive this gallery and revoke its guest links? Photographs and history will be preserved.'" @cancel="lifecycleOpen = false" @confirm="changeLifecycle" />
    <div class="gallery-stack gallery-reference-workspace">
        <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
        <p v-if="notice" role="status" class="success-callout">{{ notice }}</p>

        <UiCard v-if="loading && !gallery">
            <div class="admin-loading" role="status">
                <LoadingIndicator />
                <span>Loading gallery workspace…</span>
            </div>
        </UiCard>

        <template v-else-if="gallery">
            <header class="gallery-reference-header">
                <nav class="gallery-reference-breadcrumb" aria-label="Gallery breadcrumb">
                    <UiPageLink href="/galleries" @navigate="emit('navigate', $event)">Galleries</UiPageLink>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page">{{ gallery.title }}</span>
                </nav>
                <div class="gallery-reference-title">
                    <div>
                        <div class="gallery-title-row">
                            <h1>{{ gallery.title }}</h1>
                            <span v-if="gallery.is_locked" class="status-pill"><AppIcon name="lock" />Locked</span>
                        </div>
                        <p>Manage, organize and share photographs</p>
                    </div>
                    <UiButton v-if="gallery.status !== 'archived'" class="gallery-share-button" aria-label="Share gallery" @click="shareModalOpen = true">
                        <AppIcon name="share" />Share
                    </UiButton>
                </div>
                <nav class="gallery-reference-tabs" role="tablist" aria-label="Gallery workspace sections" @keydown="selectTabWithKeyboard">
                    <button v-for="tab in tabs" :id="'gallery-tab-' + tab.id" :key="tab.id" type="button" role="tab"
                        :aria-selected="activeTab === tab.id" :aria-controls="'gallery-panel-' + tab.id"
                        :tabindex="activeTab === tab.id ? 0 : -1" @click="activeTab = tab.id">{{ tab.label }}</button>
                </nav>
            </header>

            <section id="gallery-panel-photos" v-show="activeTab === 'photos'" class="gallery-reference-panel" role="tabpanel" aria-labelledby="gallery-tab-photos">
                <GoogleDriveSettingsCard v-if="hasDriveCard" ref="driveCard"
                    :storage-api="storageApi" :gallery-api="galleryApi" :can-view="canView" :can-manage="canManage"
                    :gallery-id="galleryId" :archived="gallery.status === 'archived'" @changed="schedulePhotoRefresh" />

                <UiCard class="gallery-reference-card gallery-photos-card" aria-labelledby="gallery-photos-heading">
                    <div class="gallery-toolbar gallery-photos-toolbar">
                        <h2 id="gallery-photos-heading">All photographs <span v-if="gallery.photo_count" class="sr-only">({{ gallery.photo_count }})</span></h2>
                        <div v-if="assets.length" class="gallery-photos-tools">
                            <UiButton ref="searchButton" variant="ghost" class="gallery-icon-button" aria-label="Search photographs on this page"
                                :aria-expanded="searchOpen" aria-controls="gallery-photo-filter" @click="toggleSearch"><AppIcon name="search" /></UiButton>
                            <UiButton variant="ghost" class="gallery-icon-button" aria-label="Compact photo grid"
                                :aria-pressed="compactGrid" @click="compactGrid = !compactGrid"><AppIcon name="grid" /></UiButton>
                        </div>
                    </div>
                    <div id="gallery-photo-filter" v-show="searchOpen && assets.length" class="gallery-photos-filter">
                        <TextInput id="gallery-photo-search" ref="searchField" v-model="photoQuery" label="Search this page"
                            type="search" placeholder="Search by filename" @keydown.esc.stop="toggleSearch" />
                    </div>

                    <LocalPhotoUpload v-if="canChangeSettings && gallery.local_uploads_enabled && !gallery.drive_originals_required"
                        :gallery-api="galleryApi" :gallery-id="galleryId" :agency-id="agency?.id" @uploaded="schedulePhotoRefresh" />
                    <EmptyState v-if="assets.length === 0 && !loading" icon="image" title="No photographs yet"
                        :description="canChangeSettings ? 'Add photographs to start this gallery.' : 'Photographs will appear here when they are added.'">
                        <UiButton v-if="driveCard?.canUpload" @click="driveCard.openUpload()"><AppIcon name="upload" />Upload photos</UiButton>
                    </EmptyState>
                    <p v-else-if="loading && !assets.length" role="status"><LoadingIndicator /> Loading photographs…</p>
                    <p v-else-if="!filteredAssets.length" class="gallery-photos-no-results" role="status">No photographs on this page match your search.</p>

                    <div v-else class="gallery-reference-photos" :class="{ 'is-compact': compactGrid }">
                        <article v-for="item in filteredAssets" :key="item.asset_id + '-v' + item.asset_version" class="gallery-reference-photo">
                            <button type="button" class="gallery-reference-photo-frame" :aria-label="item.original_filename"
                                :disabled="!isVisiblePhoto(item)" @click="openLightbox(item, $event.currentTarget)">
                                <img v-if="assetBlobUrls[item.thumbnail_url]" :src="assetBlobUrls[item.thumbnail_url]" :alt="item.original_filename" loading="lazy" />
                                <span v-else-if="!isVisiblePhoto(item) || thumbnailFailures[item.thumbnail_url] || !item.thumbnail_url" class="gallery-photo-unavailable">
                                    <AppIcon name="image" />Preview unavailable
                                </span>
                                <span v-else class="sr-only">Loading preview…</span>
                            </button>
                            <UiButton v-if="thumbnailFailures[item.thumbnail_url]" variant="secondary" class="gallery-photo-retry"
                                @click="fetchThumbnail(item.thumbnail_url, assetAbort.signal)">Retry preview</UiButton>
                        </article>
                    </div>
                    <ListPagination v-if="assetsMeta && assetsMeta.last_page > 1" :meta="assetsMeta" @page="assetPage = $event" />
                </UiCard>
            </section>

            <!-- TAB 2: AI SEARCH -->
            <section id="gallery-panel-ai" v-show="activeTab === 'ai'" class="gallery-reference-panel" role="tabpanel" aria-labelledby="gallery-tab-ai">
                <UiCard v-if="activeTab === 'ai'" class="gallery-reference-card">
                    <div class="gallery-toolbar">
                        <div>
                            <h3>Find My Photos readiness</h3>
                            <p class="gallery-subtitle">Status and counts below come from this gallery’s indexing records.</p>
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
            </section>

            <!-- TAB 3: SHARING -->
            <section id="gallery-panel-sharing" v-show="activeTab === 'sharing'" class="gallery-reference-panel" role="tabpanel" aria-labelledby="gallery-tab-sharing">
                <UiCard v-if="activeTab === 'sharing'" class="gallery-reference-card">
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
                                        v-if="grant.status === 'active'"
                                        variant="secondary"
                                        :disabled="busy"
                                        @click="copyGrantLink(grant)"
                                    >
                                        {{ copiedGrantId === grant.id ? 'Copied' : 'Copy link' }}
                                    </UiButton>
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
            </section>

            <!-- TAB 4: THEME -->
            <section id="gallery-panel-theme" v-show="activeTab === 'theme'" class="gallery-reference-panel" role="tabpanel" aria-labelledby="gallery-tab-theme">
                <GalleryThemePanel
                    v-if="activeTab === 'theme'"
                    :gallery="gallery"
                    :cover-url="coverUrl"
                    :studio-name="agency?.name || 'Pixera Studio'"
                    :can-edit="canChangeSettings"
                    :busy="busy"
                    :errors="settingsErrors"
                    @save="saveTheme"
                />
            </section>

            <!-- TAB 5: SETTINGS -->
            <section id="gallery-panel-settings" v-show="activeTab === 'settings'" class="gallery-reference-panel" role="tabpanel" aria-labelledby="gallery-tab-settings">
                <UiCard v-if="activeTab === 'settings'" class="gallery-reference-card">
                    <form class="admin-form" @submit.prevent="saveSettings">
                        <FinancialEventPicker v-if="canManage && eventLinksEnabledForActor && gallery.status !== 'archived'" :api="api" :agency="agency" operational v-model="settingsForm.event_id" :field-error="settingsErrors.event_id?.[0]" />
                        <h3>Gallery settings &amp; permissions</h3>
                        <div class="gallery-form-grid">
                            <TextInput
                                id="detail-gallery-title"
                                v-model="settingsForm.title"
                                :error="settingsErrors.title?.[0]"
                                label="Gallery title" required minlength="2" maxlength="200"
                                :disabled="!canChangeSettings"
                            />
                            <TextInput
                                id="detail-gallery-event-date"
                                v-model="settingsForm.event_date"
                                :error="settingsErrors.event_date?.[0]"
                                label="Event date"
                                type="date"
                                :disabled="!canChangeSettings"
                            />
                            <div class="gallery-lock-field">
                                <span class="field-label">Manual gallery lock</span>
                                <div class="gallery-lock-box">
                                    <div class="gallery-lock-copy">
                                        <strong>{{ gallery.is_locked ? 'Locked (Admin / Owner only)' : 'Unlocked' }}</strong>
                                        <small>{{ gallery.can_lock ? 'Block all guests and non-admin staff from opening this gallery.' : 'Only agency admins/owners can lock or unlock.' }}</small>
                                    </div>
                                    <UiButton
                                        v-if="gallery.can_lock"
                                        type="button"
                                        :variant="gallery.is_locked ? 'primary' : 'secondary'"
                                        :disabled="!canLockGallery || busy"
                                        @click="toggleLock"
                                    >
                                        <AppIcon name="lock" />{{ gallery.is_locked ? 'Unlock gallery' : 'Lock gallery' }}
                                    </UiButton>
                                </div>
                            </div>
                        </div>

                        <fieldset class="pixera-toggle-group">
                            <legend>Access &amp; download behavior</legend>
                            <label class="pixera-switch-row">
                                <span>
                                    <strong>Full gallery browsing (Optional)</strong>
                                    <small>Allow guests to browse the entire published album.</small>
                                </span>
                                <input v-model="settingsForm.full_gallery_enabled" type="checkbox" :disabled="!canChangeSettings" />
                            </label>
                            <label class="pixera-switch-row">
                                <span>
                                    <strong>AI selfie search (Find My Photos) (Optional)</strong>
                                    <small>Allow guests to locate their photos using a selfie scan.</small>
                                </span>
                                <input v-model="settingsForm.face_recognition_enabled" type="checkbox" :disabled="!canChangeSettings" />
                            </label>
                            <label class="pixera-switch-row">
                                <span>
                                    <strong>Original downloads enabled by default (Optional)</strong>
                                    <small>Newly created share links inherit this download setting.</small>
                                </span>
                                <input v-model="settingsForm.download_allowed_default" type="checkbox" :disabled="!canChangeSettings" />
                            </label>
                        </fieldset>

                        <div v-if="canChangeSettings" class="admin-actions">
                            <UiButton type="submit" :loading="busy">Save changes</UiButton>
                        </div>
                    </form>
                </UiCard>
                <UiCard v-if="activeTab === 'settings' && canManage" class="gallery-reference-card">
                    <div class="gallery-toolbar">
                        <div><h2>Gallery actions</h2><p class="gallery-meta-line">Status · {{ gallery.status }}</p></div>
                        <div class="admin-actions">
                            <UiButton v-if="gallery.status !== 'archived'" variant="secondary" :loading="busy" @click="togglePublication">
                                {{ gallery.status === 'published' ? 'Unpublish' : 'Publish gallery' }}
                            </UiButton>
                            <UiButton v-if="gallery.local_uploads_enabled || gallery.drive_originals_required" variant="secondary" :disabled="busy" @click="lifecycleOpen = true">
                                {{ gallery.status === 'archived' ? 'Restore gallery' : 'Archive gallery' }}
                            </UiButton>
                        </div>
                    </div>
                </UiCard>
            </section>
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

        <dialog
            v-if="lightboxItem"
            ref="lightboxDialog"
            class="pixera-lightbox"
            :aria-label="lightboxItem.original_filename"
            @cancel.prevent="closeLightbox"
            @keydown="handleKeydown"
        >
            <div class="pixera-lightbox-backdrop" @click="closeLightbox" />
            <div class="pixera-lightbox-panel">
                <div class="pixera-lightbox-head">
                    <div>
                        <strong>{{ lightboxItem.original_filename }}</strong>
                        <p class="gallery-meta-line">{{ lightboxIndex + 1 }} of {{ lightboxPhotos.length }} · {{ assetStatusLabel(lightboxItem) }}</p>
                    </div>
                    <div class="admin-actions">
                        <UiButton variant="secondary" :disabled="lightboxPhotos.length < 2" @click="stepLightbox(-1)">Previous</UiButton>
                        <UiButton variant="secondary" :disabled="lightboxPhotos.length < 2" @click="stepLightbox(1)">Next</UiButton>
                        <UiButton variant="secondary" autofocus @click="closeLightbox">Close</UiButton>
                    </div>
                </div>
                <div class="pixera-lightbox-body">
                    <LoadingIndicator v-if="lightboxLoading && !lightboxUrl" />
                    <img v-else-if="lightboxUrl || assetBlobUrls[lightboxItem.thumbnail_url]"
                        :src="lightboxUrl || assetBlobUrls[lightboxItem.thumbnail_url]" :alt="lightboxItem.original_filename" class="pixera-lightbox-img" />
                    <p v-else role="status">Preview unavailable.</p>
                </div>
            </div>
        </dialog>
    </div>
</template>
