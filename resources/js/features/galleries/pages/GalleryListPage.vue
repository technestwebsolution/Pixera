<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import EmptyState from '../../../components/ui/EmptyState.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import CreateGalleryModal from '../components/CreateGalleryModal.vue';
import ShareGalleryModal from '../components/ShareGalleryModal.vue';
import { formatGalleryDate, formatIndexingStatusLabel } from '../utils.js';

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
    search: '',
    status: '',
    page: 1,
    per_page: 16,
});

const createOpen = ref(props.page === '/galleries/create');
const createErrors = ref({});
const createError = ref('');

const shareTarget = ref(null);
const coverBlobUrls = reactive({});
let loadAbort = null;
let loadTicket = 0;
let searchDebounce = null;

const canManage = computed(() => props.capabilities.includes('agency.settings.update'));

const statusOptions = [
    { value: '', label: 'All galleries' },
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
            // Leave crisp monochrome cover placeholder when unavailable or aborted.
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
        const result = await props.galleryApi.listGalleries({
            status: filters.status,
            search: filters.search.trim(),
            page: filters.page,
            per_page: filters.per_page,
        });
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

async function handleCreateGallery(payload) {
    if (!canManage.value || busy.value) return;
    createErrors.value = {};
    createError.value = '';
    busy.value = true;

    try {
        const result = await props.galleryApi.createGallery(payload);
        createOpen.value = false;
        notice.value = 'Gallery draft created.';
        if (result?.data?.id) {
            emit('navigate', `/galleries/${result.data.id}`);
        } else {
            await loadGalleries();
        }
    } catch (failure) {
        createError.value = failure?.message || 'Unable to create gallery.';
        createErrors.value = failure?.fields || {};
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

function closeCreateModal() {
    createOpen.value = false;
    createError.value = '';
    createErrors.value = {};
    if (props.page === '/galleries/create') {
        emit('navigate', '/galleries');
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
            notice.value = `"${item.title}" is now Published.`;
        }
        await loadGalleries();
    } catch (failure) {
        error.value = failure?.message || 'Unable to update gallery publication status.';
        if ([401, 409, 419].includes(failure?.status)) emit('expired');
    } finally {
        busy.value = false;
    }
}

function handleSearchInput(val) {
    filters.search = val;
    filters.page = 1;
    if (searchDebounce) clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        void loadGalleries();
    }, 220);
}

watch(() => props.page, (current) => {
    createOpen.value = current === '/galleries/create';
});

watch(() => [filters.status, filters.page], () => {
    void loadGalleries();
}, { immediate: true });

onBeforeUnmount(() => {
    if (searchDebounce) clearTimeout(searchDebounce);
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
            <div class="gallery-list-header">
                <div>
                    <h2>Event galleries</h2>
                    <p class="gallery-subtitle">Organize client collections, AI face search readiness, and private share links.</p>
                </div>
                <UiButton v-if="canManage" @click="createOpen = true">
                    Create gallery
                </UiButton>
            </div>

            <div class="gallery-filter-bar">
                <div class="gallery-search-field">
                    <TextInput
                        id="gallery-search-input"
                        :model-value="filters.search"
                        label="Search galleries"
                        placeholder="Filter by event or gallery title…"
                        @update:model-value="handleSearchInput"
                    />
                </div>
                <div class="gallery-status-field">
                    <UiSelect
                        id="gallery-status-filter"
                        v-model="filters.status"
                        label="Status"
                        @update:model-value="filters.page = 1"
                    >
                        <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                    </UiSelect>
                </div>
            </div>
        </UiCard>

        <UiCard>
            <div v-if="loading" class="gallery-card-grid" role="status" aria-label="Loading galleries">
                <div v-for="n in 4" :key="n" class="gallery-skeleton-card">
                    <div class="gallery-skeleton-cover" />
                    <div class="gallery-skeleton-body">
                        <div class="gallery-skeleton-line wide" />
                        <div class="gallery-skeleton-line" />
                    </div>
                </div>
            </div>

            <EmptyState
                v-else-if="galleries.length === 0"
                title="No galleries match this view"
                description="Create a new gallery or clear your search and status filters."
            >
                <UiButton v-if="canManage" @click="createOpen = true">Create gallery</UiButton>
            </EmptyState>

            <template v-else>
                <div class="gallery-card-grid">
                    <article v-for="item in galleries" :key="item.id" class="gallery-card">
                        <button type="button" class="gallery-cover-frame" @click="emit('navigate', `/galleries/${item.id}`)">
                            <img
                                v-if="coverBlobUrls[item.id]"
                                :src="coverBlobUrls[item.id]"
                                :alt="item.title"
                                loading="lazy"
                                class="gallery-cover-img"
                            />
                            <span v-else class="gallery-cover-placeholder">
                                {{ item.photo_count > 0 ? 'Loading cover preview…' : 'Empty gallery' }}
                            </span>
                            <div class="gallery-cover-badges">
                                <span class="status-pill status-pill-overlay">{{ item.status }}</span>
                                <span v-if="item.share_summary?.has_active_link" class="status-pill status-pill-overlay">Shared</span>
                            </div>
                        </button>

                        <div class="gallery-card-body">
                            <div class="gallery-card-head">
                                <h3 class="gallery-card-title" @click="emit('navigate', `/galleries/${item.id}`)">
                                    {{ item.title }}
                                </h3>
                            </div>

                            <p class="gallery-meta-line">
                                <span v-if="item.event_date || item.created_at">
                                    {{ formatGalleryDate(item.event_date || item.created_at) }} ·
                                </span>
                                {{ item.photo_count }} {{ item.photo_count === 1 ? 'photo' : 'photos' }}
                            </p>

                            <p class="gallery-ai-pill-line">
                                <span class="status-pill">
                                    {{ item.face_indexing?.human_status || formatIndexingStatusLabel(item.face_indexing?.status) }}
                                </span>
                                <small v-if="(item.face_indexing?.eligible_photos ?? 0) > 0" class="gallery-meta-line">
                                    {{ item.face_indexing.indexed_photos }} indexed
                                </small>
                            </p>

                            <div class="gallery-card-actions">
                                <UiButton variant="primary" @click="emit('navigate', `/galleries/${item.id}`)">
                                    Open
                                </UiButton>
                                <UiButton
                                    variant="secondary"
                                    @click="shareTarget = item"
                                >
                                    Share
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

        <CreateGalleryModal
            :open="createOpen"
            :busy="busy"
            :server-errors="createErrors"
            :server-error="createError"
            @close="closeCreateModal"
            @create="handleCreateGallery"
        />

        <ShareGalleryModal
            :open="Boolean(shareTarget)"
            :gallery-api="galleryApi"
            :gallery="shareTarget"
            :can-manage="canManage"
            :cover-url="shareTarget ? (coverBlobUrls[shareTarget.id] || '') : ''"
            @close="shareTarget = null"
            @updated="loadGalleries"
            @expired="emit('expired')"
        />
    </div>
</template>
