<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import FaceIndexingProgressCard from '../../administration/components/FaceIndexingProgressCard.vue';

const props = defineProps({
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

const gallery = ref(null);
const grants = ref([]);
const assets = ref([]);
const assetsMeta = ref(null);
const assetPage = ref(1);

const settingsForm = reactive({
    title: '',
    full_gallery_enabled: true,
    face_recognition_enabled: true,
    biometric_indexing_authorized: true,
    download_allowed_default: true,
    expires_at: '',
});

const grantForm = reactive({
    subject_label: 'Guest visitor',
    allowed_mode: 'both',
    download_allowed: true,
    expires_at: '',
});
const issuedAccess = ref(null);
const copiedNotice = ref('');

const assetBlobUrls = reactive({});
const lightboxItem = ref(null);
const lightboxUrl = ref('');
const lightboxLoading = ref(false);

let assetAbort = null;
let loadTicket = 0;

const canView = computed(() => props.capabilities.includes('agency.settings.view'));
const canManage = computed(() => props.capabilities.includes('agency.settings.update'));

const grantModeOptions = [
    { value: 'both', label: 'Find My Photos + Full Gallery' },
    { value: 'personalized', label: 'Find My Photos only' },
    { value: 'full', label: 'Full Gallery only' },
];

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
            // Keep neutral tile placeholder if aborted or unavailable.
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
            props.galleryApi.listAssets(props.galleryId, { page: assetPage.value, per_page: 24 }),
        ]);
        if (ticket !== loadTicket) return;

        const data = detailRes.data;
        gallery.value = data;
        grants.value = data?.grants || [];
        settingsForm.title = data?.title || '';
        settingsForm.full_gallery_enabled = Boolean(data?.full_gallery_enabled);
        settingsForm.face_recognition_enabled = Boolean(data?.face_recognition_enabled);
        settingsForm.biometric_indexing_authorized = Boolean(data?.biometric_indexing_authorized);
        settingsForm.download_allowed_default = Boolean(data?.download_allowed_default);
        settingsForm.expires_at = toDatetimeLocal(data?.expires_at);
        grantForm.download_allowed = Boolean(data?.download_allowed_default);

        assets.value = assetsRes.data || [];
        assetsMeta.value = assetsRes.meta || null;
        void hydrateAssetThumbnails(assets.value, ticket, assetAbort.signal);
    } catch (failure) {
        if (ticket !== loadTicket) return;
        error.value = failure?.message || 'Unable to load gallery details.';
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
            full_gallery_enabled: Boolean(settingsForm.full_gallery_enabled),
            face_recognition_enabled: Boolean(settingsForm.face_recognition_enabled),
            biometric_indexing_authorized: Boolean(settingsForm.biometric_indexing_authorized),
            download_allowed_default: Boolean(settingsForm.download_allowed_default),
            expires_at: settingsForm.expires_at ? new Date(settingsForm.expires_at).toISOString() : null,
        });
        notice.value = 'Gallery settings saved.';
        await loadDetail();
    } catch (failure) {
        error.value = failure?.message || 'Unable to save gallery settings.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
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
            notice.value = 'Gallery unpublished to Draft.';
        } else {
            await props.galleryApi.publishGallery(props.galleryId);
            notice.value = 'Gallery published for authorized guest access.';
        }
        await loadDetail();
    } catch (failure) {
        error.value = failure?.message || 'Unable to change publication state.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function submitIssueGrant() {
    if (!canManage.value || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    copiedNotice.value = '';
    try {
        const result = await props.galleryApi.issueGrant(props.galleryId, {
            subject_label: grantForm.subject_label.trim() || 'Guest visitor',
            allowed_mode: grantForm.allowed_mode,
            download_allowed: Boolean(grantForm.download_allowed),
            ...(grantForm.expires_at ? { expires_at: new Date(grantForm.expires_at).toISOString() } : {}),
        });
        issuedAccess.value = result.data || null;
        notice.value = 'Guest capability credential issued. Share via private channel; token is not placed in the URL.';
        await loadDetail();
    } catch (failure) {
        error.value = failure?.message || 'Unable to issue guest grant.';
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
        notice.value = 'Guest grant revoked.';
        await loadDetail();
    } catch (failure) {
        error.value = failure?.message || 'Unable to revoke guest grant.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function copyIssuedDetails() {
    if (!issuedAccess.value || !navigator?.clipboard?.writeText) return;
    const text = [
        `Gallery link: ${issuedAccess.value.guest_url}?agency_id=${issuedAccess.value.agency_reference}`,
        `Agency reference: ${issuedAccess.value.agency_reference}`,
        `Access credential: ${issuedAccess.value.access_credential}`,
    ].join('\n');
    try {
        await navigator.clipboard.writeText(text);
        copiedNotice.value = 'Guest link and credentials copied to clipboard.';
    } catch {
        copiedNotice.value = 'Copy unavailable in this browser context; select the credential above manually.';
    }
}

async function openLightbox(item) {
    lightboxItem.value = item;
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

function closeLightbox() {
    lightboxItem.value = null;
    if (lightboxUrl.value) {
        URL.revokeObjectURL(lightboxUrl.value);
        lightboxUrl.value = '';
    }
}

function guestEntryUrl() {
    if (!gallery.value?.agency_id) return `/gallery/${props.galleryId}`;
    return `/gallery/${props.galleryId}?agency_id=${encodeURIComponent(gallery.value.agency_id)}`;
}

function assetStatusLabel(item) {
    if (item.biometric_excluded) return 'Excluded';
    switch (item.index_status) {
        case 'indexed': return `Indexed · ${item.indexed_face_count} ${item.indexed_face_count === 1 ? 'face' : 'faces'}`;
        case 'no_faces': return 'No faces';
        case 'pending': return 'Queued';
        case 'processing': return 'Indexing';
        case 'failed': return 'Failed';
        case 'reconciliation_required': return 'Needs check';
        default: return 'Not queued';
    }
}

watch(() => [props.galleryId, assetPage.value], () => {
    void loadDetail();
}, { immediate: true });

onBeforeUnmount(() => {
    loadTicket++;
    abortAssetFetch();
    revokeAssetBlobs();
});
</script>

<template>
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
                <div class="gallery-toolbar">
                    <div>
                        <button type="button" class="link-button" @click="emit('navigate', '/galleries')">
                            ← Back to galleries
                        </button>
                        <div class="gallery-title-row">
                            <h2>{{ gallery.title }}</h2>
                            <span class="status-pill">{{ gallery.status }}</span>
                        </div>
                        <p class="gallery-subtitle">
                            {{ gallery.photo_count }} photos · Storage: {{ gallery.google_drive_connected ? 'Google Drive connected' : 'Private studio vault' }}
                        </p>
                    </div>
                    <div class="admin-actions">
                        <a :href="guestEntryUrl()" target="_blank" rel="noopener noreferrer" class="button button-secondary">
                            Open guest page
                        </a>
                        <UiButton v-if="canManage" :loading="busy" @click="togglePublication">
                            {{ gallery.status === 'published' ? 'Unpublish' : 'Publish gallery' }}
                        </UiButton>
                    </div>
                </div>
            </UiCard>

            <div class="gallery-two-col">
                <UiCard>
                    <form class="admin-form" @submit.prevent="saveSettings">
                        <h3>Gallery settings</h3>
                        <div class="gallery-form-grid">
                            <TextInput
                                id="detail-gallery-title"
                                v-model="settingsForm.title"
                                label="Title"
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
                        <div class="gallery-check-row">
                            <label class="checkbox-label">
                                <input v-model="settingsForm.full_gallery_enabled" type="checkbox" :disabled="!canManage" />
                                <span>Full gallery access enabled</span>
                            </label>
                            <label class="checkbox-label">
                                <input v-model="settingsForm.face_recognition_enabled" type="checkbox" :disabled="!canManage" />
                                <span>Guest selfie face search enabled</span>
                            </label>
                            <label class="checkbox-label">
                                <input v-model="settingsForm.biometric_indexing_authorized" type="checkbox" :disabled="!canManage" />
                                <span>Biometric indexing authorized</span>
                            </label>
                            <label class="checkbox-label">
                                <input v-model="settingsForm.download_allowed_default" type="checkbox" :disabled="!canManage" />
                                <span>Original download enabled (watermark off)</span>
                            </label>
                        </div>
                        <div v-if="canManage" class="admin-actions">
                            <UiButton type="submit" :loading="busy">Save gallery settings</UiButton>
                        </div>
                    </form>
                </UiCard>

                <UiCard>
                    <h3>SightRadar face indexing</h3>
                    <FaceIndexingProgressCard
                        :storage-api="storageApi"
                        :can-view="canView"
                        :can-manage="canManage"
                        :gallery-id="galleryId"
                    />
                </UiCard>
            </div>

            <UiCard>
                <h3>Guest access &amp; capability grants</h3>
                <p class="gallery-subtitle">
                    Issue time-limited guest credentials without exposing tokens in URL query strings.
                </p>

                <form v-if="canManage" class="gallery-subpanel admin-form" @submit.prevent="submitIssueGrant">
                    <div class="gallery-form-grid">
                        <TextInput
                            id="grant-subject-label"
                            v-model="grantForm.subject_label"
                            label="Guest label"
                            placeholder="e.g. Client Guest"
                        />
                        <UiSelect
                            id="grant-allowed-mode"
                            v-model="grantForm.allowed_mode"
                            label="Access mode"
                        >
                            <option v-for="opt in grantModeOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </UiSelect>
                        <TextInput
                            id="grant-expires-at"
                            v-model="grantForm.expires_at"
                            label="Expires at (optional)"
                            type="datetime-local"
                        />
                    </div>
                    <label class="checkbox-label">
                        <input v-model="grantForm.download_allowed" type="checkbox" />
                        <span>Allow original downloads on this grant</span>
                    </label>
                    <div class="admin-actions">
                        <UiButton type="submit" :loading="busy">Issue guest access</UiButton>
                    </div>
                </form>

                <div v-if="issuedAccess" class="gallery-credential-box" role="status">
                    <p><strong>Newly issued credential (displayed once in memory):</strong></p>
                    <p>Guest URL: <code>{{ issuedAccess.guest_url }}?agency_id={{ issuedAccess.agency_reference }}</code></p>
                    <p>Agency reference: <code>{{ issuedAccess.agency_reference }}</code></p>
                    <p>Access credential: <code>{{ issuedAccess.access_credential }}</code></p>
                    <div class="admin-actions">
                        <UiButton type="button" variant="secondary" @click="copyIssuedDetails">
                            Copy guest access details
                        </UiButton>
                        <span v-if="copiedNotice"><small>{{ copiedNotice }}</small></span>
                    </div>
                </div>

                <EmptyState
                    v-if="grants.length === 0"
                    title="No guest grants issued yet"
                    description="Issue a guest grant above to generate private credentials for event attendees."
                />

                <div v-else class="gallery-grant-list">
                    <div v-for="grant in grants" :key="grant.id" class="gallery-grant-row">
                        <div>
                            <strong>{{ grant.subject_label }}</strong>
                            <p class="gallery-meta-line">
                                Mode: {{ grant.allowed_mode }} · Downloads: {{ grant.download_allowed ? 'Allowed' : 'Disabled' }} · Status: {{ grant.status }}
                            </p>
                        </div>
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
            </UiCard>

            <UiCard>
                <div class="gallery-toolbar">
                    <h3>Event photographs</h3>
                    <span class="gallery-meta-line">{{ assets.length }} visible on this page</span>
                </div>

                <EmptyState
                    v-if="assets.length === 0"
                    title="No photographs in this gallery"
                    description="Sync from Google Drive or prepare staged gallery photos to manage assets here."
                />

                <template v-else>
                    <div class="guest-photo-grid">
                        <article v-for="item in assets" :key="item.asset_id + '-v' + item.asset_version" class="guest-photo-tile">
                            <button type="button" class="guest-thumb-frame" @click="openLightbox(item)">
                                <img
                                    v-if="assetBlobUrls[item.asset_id]"
                                    :src="assetBlobUrls[item.asset_id]"
                                    :alt="item.original_filename"
                                    class="guest-thumb-img"
                                />
                                <span v-else class="guest-thumb-placeholder">Loading thumbnail…</span>
                            </button>
                            <div class="gallery-asset-meta">
                                <span class="gallery-filename">{{ item.original_filename }}</span>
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
        </template>

        <div v-if="lightboxItem" class="pixera-lightbox" role="dialog" aria-modal="true" :aria-label="lightboxItem.original_filename">
            <div class="pixera-lightbox-backdrop" @click="closeLightbox" />
            <div class="pixera-lightbox-panel">
                <div class="pixera-lightbox-head">
                    <strong>{{ lightboxItem.original_filename }}</strong>
                    <UiButton variant="secondary" @click="closeLightbox">Close</UiButton>
                </div>
                <div class="pixera-lightbox-body">
                    <LoadingIndicator v-if="lightboxLoading && !lightboxUrl" />
                    <img v-if="lightboxUrl" :src="lightboxUrl" :alt="lightboxItem.original_filename" class="pixera-lightbox-img" />
                </div>
            </div>
        </div>
    </div>
</template>
