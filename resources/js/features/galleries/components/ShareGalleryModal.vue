<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import { renderQrPngDataUrl, renderQrSvg } from '../qrCode.js';
import {
    buildWhatsAppShareUrl,
    formatGalleryDate,
    formatShareModeLabel,
    isLocalhostOrigin,
    normalizeShareUrlForBrowser,
} from '../utils.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    galleryApi: { type: Object, required: true },
    gallery: { type: Object, default: null },
    canManage: { type: Boolean, default: false },
    coverUrl: { type: String, default: '' },
});

const emit = defineEmits(['close', 'updated', 'expired']);

const dialog = ref(null);
const loading = ref(false);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const copied = ref(false);
const grants = ref([]);
const activeShare = ref(null);

const options = reactive({
    allowed_mode: 'both',
    download_allowed: true,
    expires_in_hours: '168',
});

const modeChoices = [
    { value: 'both', label: 'Find My Photos + Full Gallery' },
    { value: 'personalized', label: 'Find My Photos only' },
    { value: 'full', label: 'Full Gallery only' },
];

const expiryChoices = [
    { value: '48', label: '48 hours' },
    { value: '168', label: '7 days' },
    { value: '720', label: '30 days' },
];

const resolvedShareUrl = computed(() => {
    if (!activeShare.value?.share_url && !activeShare.value?.share_path) return '';
    return normalizeShareUrlForBrowser(activeShare.value.share_url, activeShare.value.share_path);
});

const qrSvgMarkup = computed(() => {
    if (!resolvedShareUrl.value) return '';
    try {
        return renderQrSvg(resolvedShareUrl.value, { sizePx: 204, margin: 3 });
    } catch {
        return '';
    }
});

const activeGrantsCount = computed(() => grants.value.filter(g => g.status === 'active').length);
const localOnlyWarning = computed(() => isLocalhostOrigin(resolvedShareUrl.value));

async function loadShareDetails() {
    if (!props.gallery?.id) return;
    loading.value = true;
    error.value = '';
    try {
        const res = await props.galleryApi.getGallery(props.gallery.id);
        grants.value = res?.data?.grants || [];
        options.download_allowed = Boolean(res?.data?.download_allowed_default ?? true);
    } catch (failure) {
        error.value = failure?.message || 'Unable to load sharing status.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        loading.value = false;
    }
}

watch(
    () => [props.open, props.gallery?.id],
    async ([isOpen, nextGalleryId], [wasOpen, prevGalleryId] = [false, null]) => {
        await nextTick();
        if (!isOpen) {
            if (dialog.value?.open) {
                dialog.value?.close();
            }
            return;
        }

        const openingNow = !wasOpen;
        const galleryChanged = nextGalleryId !== prevGalleryId;
        if (openingNow || galleryChanged) {
            notice.value = '';
            error.value = '';
            copied.value = false;
            activeShare.value = null;
        }
        if (!dialog.value?.open) {
            dialog.value?.showModal();
        }
        if (openingNow || galleryChanged) {
            await loadShareDetails();
        }
    },
);

onBeforeUnmount(() => {
    if (dialog.value?.open) {
        dialog.value.close();
    }
});

async function generateOrRotateLink() {
    if (!props.canManage || !props.gallery?.id || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    copied.value = false;
    try {
        const payload = {
            subject_label: `${props.gallery.title} guest link`,
            allowed_mode: options.allowed_mode,
            download_allowed: Boolean(options.download_allowed),
            expires_in_hours: Number(options.expires_in_hours || 168),
        };
        const res = activeGrantsCount.value > 0
            ? await props.galleryApi.rotateShareLink(props.gallery.id, payload)
            : await props.galleryApi.issueGrant(props.gallery.id, payload);

        activeShare.value = res?.data || null;
        notice.value = activeGrantsCount.value > 0
            ? 'Previous share links rotated. Copy or scan your new private link below.'
            : 'Share link created. Guests can open it directly without tokens or manual codes.';
        await loadShareDetails();
        emit('updated');
    } catch (failure) {
        error.value = failure?.message || 'Unable to create share link.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function revokeLink(grantId) {
    if (!props.canManage || !props.gallery?.id || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        await props.galleryApi.revokeGrant(props.gallery.id, grantId);
        if (activeShare.value?.grant?.id === grantId) {
            activeShare.value = null;
        }
        notice.value = 'Share link revoked. Guests opening that link will immediately be denied access.';
        await loadShareDetails();
        emit('updated');
    } catch (failure) {
        error.value = failure?.message || 'Unable to revoke share link.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function copyShareLink() {
    if (!resolvedShareUrl.value) return;
    try {
        await navigator.clipboard.writeText(resolvedShareUrl.value);
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 2400);
    } catch {
        error.value = 'Clipboard copy unavailable here; copy the URL directly from the box.';
    }
}

function downloadQrSvg() {
    if (!qrSvgMarkup.value) return;
    const blob = new Blob([qrSvgMarkup.value], { type: 'image/svg+xml;charset=utf-8' });
    triggerDownload(URL.createObjectURL(blob), `${slugFilename()}-qr.svg`, true);
}

function downloadQrPng() {
    if (!resolvedShareUrl.value) return;
    const dataUrl = renderQrPngDataUrl(resolvedShareUrl.value, { modulePx: 12, margin: 4 });
    if (!dataUrl) return;
    triggerDownload(dataUrl, `${slugFilename()}-qr.png`, false);
}

function triggerDownload(href, filename, revoke) {
    const link = document.createElement('a');
    link.href = href;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    if (revoke) {
        setTimeout(() => URL.revokeObjectURL(href), 1500);
    }
}

function slugFilename() {
    const raw = String(props.gallery?.slug || props.gallery?.title || 'pixera-gallery')
        .toLowerCase()
        .replace(/[^a-z0-9-]+/g, '-')
        .replace(/^-|-$/g, '');
    return raw || 'pixera-gallery';
}

function openGuestPreview() {
    if (!resolvedShareUrl.value) return;
    window.open(resolvedShareUrl.value, '_blank', 'noopener,noreferrer');
}

function handleClose() {
    if (busy.value) return;
    emit('close');
}
</script>

<template>
    <dialog
        ref="dialog"
        class="pixera-modal pixera-modal-wide"
        aria-labelledby="share-gallery-modal-title"
        @cancel.prevent="handleClose"
    >
        <div class="pixera-modal-head">
            <div class="share-modal-title-block">
                <img v-if="coverUrl" :src="coverUrl" :alt="gallery?.title || 'Gallery cover'" class="share-modal-thumb" />
                <div>
                    <h2 id="share-gallery-modal-title">Share gallery</h2>
                    <p class="gallery-subtitle">
                        {{ gallery?.title || 'Gallery' }}
                        <span v-if="gallery?.event_date"> · {{ formatGalleryDate(gallery.event_date) }}</span>
                    </p>
                </div>
            </div>
            <button
                type="button"
                class="studio-icon-button"
                aria-label="Close share gallery dialog"
                :disabled="busy"
                @click="handleClose"
            >
                <span aria-hidden="true">×</span>
            </button>
        </div>

        <p v-if="gallery && gallery.status !== 'published'" class="error-callout" role="status">
            This gallery is currently a Draft. Publish it before guests open the shared link.
        </p>
        <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
        <p v-if="notice" role="status" class="success-callout">{{ notice }}</p>

        <div class="share-modal-body">
            <div v-if="canManage" class="share-controls-panel">
                <div class="gallery-form-grid">
                    <UiSelect id="share-mode-select" v-model="options.allowed_mode" label="Guest viewing mode">
                        <option v-for="m in modeChoices" :key="m.value" :value="m.value">{{ m.label }}</option>
                    </UiSelect>
                    <UiSelect id="share-expiry-select" v-model="options.expires_in_hours" label="Link validity">
                        <option v-for="e in expiryChoices" :key="e.value" :value="e.value">{{ e.label }}</option>
                    </UiSelect>
                </div>

                <label class="checkbox-label">
                    <input v-model="options.download_allowed" type="checkbox" />
                    <span>Allow guests opening this link to download original photos</span>
                </label>

                <div class="admin-actions">
                    <UiButton :loading="busy" @click="generateOrRotateLink">
                        {{ activeGrantsCount > 0 ? 'Generate fresh link & rotate previous' : 'Create share link & QR' }}
                    </UiButton>
                </div>
            </div>

            <div v-if="resolvedShareUrl" class="share-result-grid">
                <div class="share-qr-card">
                    <div class="pixera-qr-box" v-html="qrSvgMarkup" />
                    <div class="share-qr-actions">
                        <UiButton type="button" variant="secondary" @click="downloadQrPng">Download QR PNG</UiButton>
                        <UiButton type="button" variant="secondary" @click="downloadQrSvg">SVG</UiButton>
                    </div>
                </div>

                <div class="share-link-card">
                    <label for="generated-share-url" class="share-url-label">One-click private gallery link</label>
                    <div class="share-url-row">
                        <input
                            id="generated-share-url"
                            type="text"
                            readonly
                            :value="resolvedShareUrl"
                            @focus="$event.target.select()"
                        />
                        <UiButton type="button" @click="copyShareLink">
                            {{ copied ? 'Copied' : 'Copy link' }}
                        </UiButton>
                    </div>
                    <div class="admin-actions">
                        <UiButton type="button" variant="secondary" @click="openGuestPreview">Open guest gallery</UiButton>
                        <a
                            :href="buildWhatsAppShareUrl(gallery?.title, resolvedShareUrl)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="button button-secondary"
                        >
                            Share via WhatsApp
                        </a>
                    </div>
                    <p class="gallery-meta-line">
                        Guests enter straight into the gallery — no codes, studio IDs, or passwords required.
                    </p>
                    <p v-if="localOnlyWarning" class="gallery-meta-line">
                        Local preview note: links on 127.0.0.1 open only on this computer. Use your live domain or LAN address when sharing to mobile phones.
                    </p>
                </div>
            </div>

            <div class="share-history-panel">
                <h3>Active &amp; recent links</h3>
                <div v-if="loading" class="admin-loading" role="status">
                    <LoadingIndicator />
                    <span>Checking share links…</span>
                </div>
                <EmptyState
                    v-else-if="grants.length === 0"
                    title="No share links generated yet"
                    description="Create a private share link above to copy, share on WhatsApp, or print as a QR code."
                />
                <div v-else class="gallery-grant-list">
                    <div v-for="grant in grants" :key="grant.id" class="gallery-grant-row">
                        <div>
                            <strong>{{ formatShareModeLabel(grant.allowed_mode) }}</strong>
                            <p class="gallery-meta-line">
                                Downloads: {{ grant.download_allowed ? 'Allowed' : 'Disabled' }}
                                <span v-if="grant.expires_at"> · Expires {{ formatGalleryDate(grant.expires_at) }}</span>
                            </p>
                        </div>
                        <div class="admin-actions">
                            <span class="status-pill">{{ grant.status }}</span>
                            <UiButton
                                v-if="canManage && grant.status === 'active'"
                                variant="secondary"
                                :disabled="busy"
                                @click="revokeLink(grant.id)"
                            >
                                Revoke
                            </UiButton>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </dialog>
</template>
