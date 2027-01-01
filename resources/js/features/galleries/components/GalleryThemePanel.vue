<script setup>
import { computed, reactive, ref, watch } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import {
    GALLERY_COLOR_MODES,
    GALLERY_PADDINGS,
    GALLERY_PHOTO_SIZES,
    GALLERY_TEMPLATES,
    GALLERY_THEME_FONTS,
    normalizeGalleryTheme,
    resolveGalleryFontCss,
} from '../galleryTheme.js';

const props = defineProps({
    gallery: { type: Object, required: true },
    coverUrl: { type: String, default: '' },
    studioName: { type: String, default: 'Pixera Studio' },
    canEdit: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    errors: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['save']);

const previewMode = ref('cover');
const draft = reactive(normalizeGalleryTheme(props.gallery?.theme));
const savedSnapshot = ref(JSON.stringify(normalizeGalleryTheme(props.gallery?.theme)));

watch(
    () => props.gallery?.theme,
    (nextTheme) => {
        const normalized = normalizeGalleryTheme(nextTheme);
        Object.assign(draft, normalized);
        savedSnapshot.value = JSON.stringify(normalized);
    },
    { deep: true },
);

const dirty = computed(() => JSON.stringify(normalizeGalleryTheme(draft)) !== savedSnapshot.value);
const fontStyle = computed(() => ({ fontFamily: resolveGalleryFontCss(draft.font) }));
const previewPhotoCount = computed(() => props.gallery?.photo_count ?? 12);

function submitTheme() {
    if (!props.canEdit || props.busy || !dirty.value) return;
    emit('save', normalizeGalleryTheme(draft));
}
</script>

<template>
    <UiCard class="gallery-reference-card gallery-theme-card">
        <div class="gallery-theme-head">
            <div>
                <h3>Gallery Theme</h3>
                <p class="gallery-theme-notice">
                    <AppIcon name="info" />
                    <span>These designs apply to the shared Pixera web gallery view.</span>
                </p>
            </div>
            <UiButton
                v-if="canEdit"
                :loading="busy"
                :disabled="!dirty"
                @click="submitTheme"
            >
                Save theme
            </UiButton>
        </div>

        <div class="gallery-theme-grid">
            <div class="gallery-theme-controls">
                <section class="gallery-theme-section">
                    <UiSelect
                        id="gallery-theme-font"
                        v-model="draft.font"
                        label="Font"
                        :disabled="!canEdit || busy"
                        :error="errors['theme.font']?.[0] || ''"
                    >
                        <option v-for="font in GALLERY_THEME_FONTS" :key="font.value" :value="font.value">
                            {{ font.label }}
                        </option>
                    </UiSelect>
                    <p class="gallery-meta-line">Choose the typography style to complement your gallery.</p>
                </section>

                <fieldset class="gallery-theme-section" :disabled="!canEdit || busy">
                    <legend>Colour Mode</legend>
                    <p class="gallery-meta-line">Choose between light or dark background for the gallery.</p>
                    <div class="gallery-choice-row gallery-choice-two">
                        <button
                            v-for="mode in GALLERY_COLOR_MODES"
                            :key="mode.value"
                            type="button"
                            class="gallery-choice-card"
                            :class="{ 'is-selected': draft.color_mode === mode.value }"
                            :aria-pressed="draft.color_mode === mode.value"
                            @click="draft.color_mode = mode.value"
                        >
                            <span class="gallery-swatch" :class="'is-' + mode.value" aria-hidden="true" />
                            <span>{{ mode.label }}</span>
                        </button>
                    </div>
                </fieldset>

                <fieldset class="gallery-theme-section" :disabled="!canEdit || busy">
                    <legend>Photo Size</legend>
                    <p class="gallery-meta-line">Choose the size of photo display in the gallery grid.</p>
                    <div class="gallery-choice-row gallery-choice-three">
                        <button
                            v-for="size in GALLERY_PHOTO_SIZES"
                            :key="size.value"
                            type="button"
                            class="gallery-choice-card"
                            :class="{ 'is-selected': draft.photo_size === size.value }"
                            :aria-pressed="draft.photo_size === size.value"
                            @click="draft.photo_size = size.value"
                        >
                            <span class="gallery-density-icon" :class="'is-' + size.value" aria-hidden="true">
                                <span v-for="n in (size.value === 'large' ? 4 : size.value === 'medium' ? 9 : 12)" :key="n" />
                            </span>
                            <span>{{ size.label }}</span>
                        </button>
                    </div>
                </fieldset>

                <fieldset class="gallery-theme-section" :disabled="!canEdit || busy">
                    <legend>Padding</legend>
                    <p class="gallery-meta-line">Choose the spacing between photos in the gallery grid.</p>
                    <div class="gallery-choice-row gallery-choice-two">
                        <button
                            v-for="pad in GALLERY_PADDINGS"
                            :key="pad.value"
                            type="button"
                            class="gallery-choice-card"
                            :class="{ 'is-selected': draft.padding === pad.value }"
                            :aria-pressed="draft.padding === pad.value"
                            @click="draft.padding = pad.value"
                        >
                            <span class="gallery-padding-icon" :class="'is-' + pad.value" aria-hidden="true">
                                <span v-for="n in 4" :key="n" />
                            </span>
                            <span>{{ pad.label }}</span>
                        </button>
                    </div>
                </fieldset>
            </div>

            <div class="gallery-theme-preview-col">
                <div class="gallery-theme-section">
                    <h4>Template</h4>
                    <p class="gallery-meta-line">Choose between different cover templates to suit your design.</p>
                    <div class="gallery-preview-tabs" role="tablist" aria-label="Theme preview view">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="previewMode === 'cover'"
                            :class="['gallery-preview-tab', { 'is-active': previewMode === 'cover' }]"
                            @click="previewMode = 'cover'"
                        >
                            Cover
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="previewMode === 'gallery'"
                            :class="['gallery-preview-tab', { 'is-active': previewMode === 'gallery' }]"
                            @click="previewMode = 'gallery'"
                        >
                            Gallery
                        </button>
                    </div>
                </div>

                <div
                    class="gallery-theme-stage"
                    :class="['is-mode-' + draft.color_mode]"
                    :style="fontStyle"
                >
                    <div class="gallery-stage-desktop" :class="['is-template-' + draft.template, 'is-mode-' + draft.color_mode]">
                        <template v-if="previewMode === 'cover'">
                            <div class="gallery-stage-cover-media">
                                <img v-if="coverUrl" :src="coverUrl" :alt="gallery.title" />
                                <div v-else class="gallery-stage-cover-placeholder" aria-hidden="true" />
                            </div>
                            <div class="gallery-stage-cover-caption">
                                <strong>{{ gallery.title }}</strong>
                                <span>{{ previewPhotoCount }} photos · {{ studioName }}</span>
                            </div>
                        </template>
                        <div
                            v-else
                            class="gallery-stage-grid"
                            :class="['is-size-' + draft.photo_size, 'is-pad-' + draft.padding]"
                        >
                            <span v-for="n in (draft.photo_size === 'large' ? 4 : draft.photo_size === 'medium' ? 6 : 8)" :key="n" class="gallery-stage-cell" />
                        </div>
                    </div>

                    <div class="gallery-stage-mobile" :class="['is-template-' + draft.template, 'is-mode-' + draft.color_mode]" aria-hidden="true">
                        <template v-if="previewMode === 'cover'">
                            <div class="gallery-stage-cover-media">
                                <img v-if="coverUrl" :src="coverUrl" alt="" />
                                <div v-else class="gallery-stage-cover-placeholder" />
                            </div>
                            <div class="gallery-stage-cover-caption">
                                <strong>{{ gallery.title }}</strong>
                                <span>{{ studioName }}</span>
                            </div>
                        </template>
                        <div
                            v-else
                            class="gallery-stage-grid is-mobile"
                            :class="['is-size-' + draft.photo_size, 'is-pad-' + draft.padding]"
                        >
                            <span v-for="n in 4" :key="n" class="gallery-stage-cell" />
                        </div>
                    </div>
                </div>

                <fieldset class="gallery-theme-section" :disabled="!canEdit || busy">
                    <legend class="sr-only">Cover templates</legend>
                    <div class="gallery-template-grid">
                        <button
                            v-for="tpl in GALLERY_TEMPLATES"
                            :key="tpl.value"
                            type="button"
                            class="gallery-template-card"
                            :class="{ 'is-selected': draft.template === tpl.value }"
                            :aria-pressed="draft.template === tpl.value"
                            @click="draft.template = tpl.value"
                        >
                            <span class="gallery-template-thumb" :class="'is-' + tpl.value" aria-hidden="true">
                                <span class="gallery-tpl-img" />
                                <span class="gallery-tpl-bar" />
                            </span>
                            <span>{{ tpl.label }}</span>
                        </button>
                    </div>
                </fieldset>
            </div>
        </div>
    </UiCard>
</template>
