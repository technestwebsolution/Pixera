<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import LoadingIndicator from '../../../components/ui/LoadingIndicator.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';

const props = defineProps({
    galleryApi: { type: Object, required: true },
    page: { type: String, default: '/galleries' },
    capabilities: { type: Array, default: () => [] },
});

const emit = defineEmits(['navigate', 'expired']);

const loading = ref(true);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const galleries = ref([]);
const meta = ref(null);
const filters = reactive({
    status: '',
    page: 1,
    per_page: 18,
});

const createOpen = ref(props.page === '/galleries/create');
const createForm = reactive({
    title: '',
    full_gallery_enabled: true,
    face_recognition_enabled: true,
    biometric_indexing_authorized: true,
    download_allowed_default: true,
    expires_at: '',
});
const createErrors = ref({});

const coverBlobUrls = reactive({});
let loadAbort = null;
let loadTicket = 0;

const canManage = computed(() => props.capabilities.includes('agency.settings.update'));

const statusOptions = [
    { value: '', label: 'All statuses' },
    { value: 'published', label: 'Published' },
    { value: 'draft', label: 'Draft' },
    { value: 'archived', label: 'Archived' },
];

function revokeCoverUrls() {
    for (const key of Object.keys(coverBlobUrls)) {
        URL.revokeObjectURL(coverBlobUrls[key]);
        delete coverBlobUrls[key];
    }
}

function abortLoads() {
    if (loadAbort) {
        loadAbort.abort();
        loadAbort = null;
    }
}

async function hydrateCovers(items, ticket, signal) {
    for (const item of items) {
        if (!item?.cover?.thumbnail_url || coverBlobUrls[item.id]) {
            continue;
        }
        try {
            const url = await props.galleryApi.fetchThumbnailBlobUrl(item.cover.thumbnail_url, { signal });
            if (ticket !== loadTicket) {
                URL.revokeObjectURL(url);
                return;
            }
            coverBlobUrls[item.id] = url;
        } catch {
            // Keep placeholder frame if a cover thumbnail fails or is aborted.
        }
    }
}

async function loadGalleries() {
    const ticket = ++loadTicket;
    abortLoads();
    loadAbort = new AbortController();
    loading.value = true;
    error.value = '';
    revokeCoverUrls();

    try {
        const result = await props.galleryApi.listGalleries(filters);
        if (ticket !== loadTicket) return;
        galleries.value = result.data || [];
        meta.value = result.meta || null;
        void hydrateCovers(galleries.value, ticket, loadAbort.signal);
    } catch (failure) {
        if (ticket !== loadTicket) return;
        error.value = failure?.message || 'Unable to load galleries.';
        if ([401, 409, 419].includes(failure?.status)) {
            emit('expired');
        }
    } finally {
        if (ticket === loadTicket) {
            loading.value = false;
        }
    }
}

async function submitCreate() {
    if (!canManage.value || busy.value) return;
    createErrors.value = {};
    error.value = '';

    if (!createForm.title.trim()) {
        createErrors.value = { title: 'Enter an event or gallery title.' };
        return;
    }

    busy.value = true;
    try {
        const payload = {
            title: createForm.title.trim(),
            full_gallery_enabled: Boolean(createForm.full_gallery_enabled),
            face_recognition_enabled: Boolean(createForm.face_recognition_enabled),
            biometric_indexing_authorized: Boolean(createForm.biometric_indexing_authorized),
            download_allowed_default: Boolean(createForm.download_allowed_default),
            ...(createForm.expires_at ? { expires_at: new Date(createForm.expires_at).toISOString() } : {}),
        };
        const result = await props.galleryApi.createGallery(payload);
        createForm.title = '';
        createForm.expires_at = '';
        createOpen.value = false;
        notice.value = 'Gallery draft created.';
        if (result?.data?.id) {
            emit('navigate', `/galleries/${result.data.id}`);
        } else {
            await loadGalleries();
        }
    } catch (failure) {
        error.value = failure?.message || 'Unable to create gallery.';
        createErrors.value = failure?.fields || {};
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

async function togglePublication(item) {
    if (!canManage.value || busy.value) return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        if (item.status === 'published') {
            await props.galleryApi.unpublishGallery(item.id);
            notice.value = `"${item.title}" moved to Draft.`;
        } else {
            await props.galleryApi.publishGallery(item.id);
            notice.value = `"${item.title}" published for authorized access.`;
        }
        await loadGalleries();
    } catch (failure) {
        error.value = failure?.message || 'Unable to update gallery publication status.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

function indexingLabel(status) {
    switch (status) {
        case 'ready': return 'Face index ready';
        case 'indexing': return 'Indexing in progress';
        case 'paused': return 'Indexing paused';
        case 'attention_required': return 'Needs attention';
        case 'disabled': return 'Face search off';
        default: return 'No indexed photos';
    }
}

watch(() => props.page, (current) => {
    createOpen.value = current === '/galleries/create';
});

watch(() => [filters.status, filters.page], () => {
    void loadGalleries();
}, { immediate: true });

onBeforeUnmount(() => {
    loadTicket++;
    abortLoads();
    revokeCoverUrls();
});
</script>

<template>
    <div class="gallery-stack">
        <p v-if="error" role="alert" class="error-callout">{{ error }}</p>
        <p v-if="notice" role="status" class="success-callout">{{ notice }}</p>

        <UiCard>
            <div class="gallery-toolbar">
                <div>
                    <h2>Client galleries</h2>
                    <p class="gallery-subtitle">Manage published collections, guest credentials, and SightRadar face indexing.</p>
                </div>
                <div class="admin-actions">
                    <UiSelect
                        id="gallery-status-filter"
                        v-model="filters.status"
                        label="Status"
                        @update:model-value="filters.page = 1"
                    >
                        <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                    </UiSelect>
                    <UiButton v-if="canManage" @click="createOpen = !createOpen">
                        {{ createOpen ? 'Close form' : 'Create gallery' }}
                    </UiButton>
                </div>
            </div>

            <form v-if="createOpen && canManage" class="gallery-subpanel admin-form" @submit.prevent="submitCreate">
                <h3>New gallery draft</h3>
                <div class="gallery-form-grid">
                    <TextInput
                        id="create-gallery-title"
                        v-model="createForm.title"
                        label="Gallery title"
                        placeholder="e.g. Studio Showcase Event"
                        :error="createErrors.title || ''"
                    />
                    <TextInput
                        id="create-gallery-expiry"
                        v-model="createForm.expires_at"
                        label="Expiration (optional)"
                        type="datetime-local"
                        :error="createErrors.expires_at || ''"
                    />
                </div>
                <div class="gallery-check-row">
                    <label class="checkbox-label">
                        <input v-model="createForm.full_gallery_enabled" type="checkbox" />
                        <span>Enable full gallery browsing</span>
                    </label>
                    <label class="checkbox-label">
                        <input v-model="createForm.face_recognition_enabled" type="checkbox" />
                        <span>Enable guest selfie search</span>
                    </label>
                    <label class="checkbox-label">
                        <input v-model="createForm.biometric_indexing_authorized" type="checkbox" />
                        <span>Biometric indexing authorized</span>
                    </label>
                    <label class="checkbox-label">
                        <input v-model="createForm.download_allowed_default" type="checkbox" />
                        <span>Allow original downloads by default</span>
                    </label>
                </div>
                <div class="admin-actions">
                    <UiButton type="submit" :loading="busy">Create draft gallery</UiButton>
                    <UiButton type="button" variant="secondary" @click="createOpen = false">Cancel</UiButton>
                </div>
            </form>
        </UiCard>

        <UiCard>
            <div v-if="loading" class="admin-loading" role="status">
                <LoadingIndicator />
                <span>Loading agency galleries…</span>
            </div>

            <EmptyState
                v-else-if="galleries.length === 0"
                title="No galleries match this view"
                description="Create a draft gallery or clear the status filter to see existing event collections."
            />

            <template v-else>
                <div class="gallery-card-grid">
                    <article v-for="item in galleries" :key="item.id" class="gallery-card">
                        <button type="button" class="gallery-cover-frame" @click="emit('navigate', `/galleries/${item.id}`)">
                            <img
                                v-if="coverBlobUrls[item.id]"
                                :src="coverBlobUrls[item.id]"
                                :alt="item.title"
                                class="gallery-cover-img"
                            />
                            <span v-else class="gallery-cover-placeholder">
                                {{ item.photo_count > 0 ? 'Loading preview…' : 'No photos yet' }}
                            </span>
                        </button>
                        <div class="gallery-card-body">
                            <div class="gallery-card-head">
                                <h3>{{ item.title }}</h3>
                                <span class="status-pill">{{ item.status }}</span>
                            </div>
                            <p class="gallery-meta-line">
                                {{ item.photo_count }} {{ item.photo_count === 1 ? 'photo' : 'photos' }} · {{ indexingLabel(item.face_indexing?.status) }}
                            </p>
                            <div class="gallery-card-actions">
                                <UiButton variant="primary" @click="emit('navigate', `/galleries/${item.id}`)">
                                    Open gallery
                                </UiButton>
                                <UiButton
                                    v-if="canManage"
                                    variant="secondary"
                                    :disabled="busy"
                                    @click="togglePublication(item)"
                                >
                                    {{ item.status === 'published' ? 'Unpublish' : 'Publish' }}
                                </UiButton>
                            </div>
                        </div>
                    </article>
                </div>

                <ListPagination
                    v-if="meta && meta.last_page > 1"
                    :meta="meta"
                    @page="filters.page = $event"
                />
            </template>
        </UiCard>
    </div>
</template>
