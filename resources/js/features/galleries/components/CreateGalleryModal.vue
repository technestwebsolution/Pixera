<script setup>
import { nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import UiButton from '../../../components/ui/UiButton.vue';
import FinancialEventPicker from '../../payments/components/FinancialEventPicker.vue';
import TextInput from '../../../components/ui/TextInput.vue';

const props = defineProps({
    api: Object,
    agency: Object,
    eventLinksEnabled: Boolean,
    open: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    serverErrors: { type: Object, default: () => ({}) },
    serverError: { type: String, default: '' },
});

const emit = defineEmits(['close', 'create']);

const dialog = ref(null);
const localErrors = reactive({});
const form = reactive({
    title: '',
    event_id: '',
    event_date: '',
    expires_at: '',
    full_gallery_enabled: true,
    face_recognition_enabled: true,
    biometric_indexing_authorized: false,
    download_allowed_default: true,
});

function resetForm() {
    form.title = '';
    form.event_id = '';
    form.event_date = '';
    form.expires_at = '';
    form.full_gallery_enabled = true;
    form.face_recognition_enabled = true;
    form.biometric_indexing_authorized = false;
    form.download_allowed_default = true;
    delete localErrors.title;
}

watch(() => props.open, async (isOpen) => {
    await nextTick();
    if (isOpen) {
        if (!dialog.value?.open) {
            dialog.value?.showModal();
        }
    } else if (dialog.value?.open) {
        dialog.value?.close();
    }
});

onBeforeUnmount(() => {
    if (dialog.value?.open) {
        dialog.value.close();
    }
});

function submitForm() {
    delete localErrors.title;
    const title = form.title.trim();
    if (title.length < 2) {
        localErrors.title = 'Enter a gallery title of at least 2 characters.';
        return;
    }

    emit('create', {
        title,
        ...(form.event_id ? {event_id: form.event_id} : {}),
        ...(form.event_date ? { event_date: form.event_date } : {}),
        ...(form.expires_at ? { expires_at: new Date(form.expires_at).toISOString() } : {}),
        full_gallery_enabled: Boolean(form.full_gallery_enabled),
        face_recognition_enabled: Boolean(form.face_recognition_enabled),
        biometric_indexing_authorized: Boolean(form.biometric_indexing_authorized),
        download_allowed_default: Boolean(form.download_allowed_default),
    });
}

function handleClose() {
    if (props.busy) return;
    resetForm();
    emit('close');
}
</script>

<template>
    <dialog
        ref="dialog"
        class="pixera-modal"
        aria-labelledby="create-gallery-modal-title"
        @cancel.prevent="handleClose"
    >
        <div class="pixera-modal-head">
            <div>
                <h2 id="create-gallery-modal-title">Create gallery</h2>
                <p class="gallery-subtitle">Set up an event collection for client browsing and AI photo search.</p>
            </div>
            <button
                type="button"
                class="studio-icon-button"
                aria-label="Close create gallery dialog"
                :disabled="busy"
                @click="handleClose"
            >
                <span aria-hidden="true">×</span>
            </button>
        </div>

        <p v-if="serverError" role="alert" class="error-callout">{{ serverError }}</p>

        <form class="admin-form pixera-modal-form" @submit.prevent="submitForm">
            <FinancialEventPicker v-if="open && eventLinksEnabled" :api="api" :agency="agency" operational v-model="form.event_id" />
            <TextInput
                id="create-gallery-title"
                v-model="form.title"
                label="Gallery name"
                placeholder="e.g. Kapoor Wedding Reception 2026"
                :error="localErrors.title || serverErrors.title || ''"
            />

            <div class="gallery-form-grid">
                <TextInput
                    id="create-gallery-event-date"
                    v-model="form.event_date"
                    label="Event date (optional)"
                    type="date"
                    :error="serverErrors.event_date || ''"
                />
                <TextInput
                    id="create-gallery-expiry"
                    v-model="form.expires_at"
                    label="Gallery expiration (optional)"
                    type="datetime-local"
                    :error="serverErrors.expires_at || ''"
                />
            </div>

            <fieldset class="pixera-toggle-group">
                <legend>Gallery experience &amp; permissions</legend>
                <label class="pixera-switch-row">
                    <span>
                        <strong>Full gallery browsing</strong>
                        <small>Guests can browse all published event photos.</small>
                    </span>
                    <input v-model="form.full_gallery_enabled" type="checkbox" />
                </label>
                <label class="pixera-switch-row">
                    <span>
                        <strong>AI selfie search (Find My Photos)</strong>
                        <small>Allow guests to match their photos privately with a selfie.</small>
                    </span>
                    <input v-model="form.face_recognition_enabled" type="checkbox" />
                </label>
                <label class="pixera-switch-row">
                    <span>
                        <strong>Allow original photo downloads</strong>
                        <small>Guests can save full-resolution files directly.</small>
                    </span>
                    <input v-model="form.download_allowed_default" type="checkbox" />
                </label>
                <label class="pixera-switch-row">
                    <span>
                        <strong>Authorize studio biometric indexing</strong>
                        <small>Required before SightRadar indexes guest faces in this gallery.</small>
                    </span>
                    <input v-model="form.biometric_indexing_authorized" type="checkbox" />
                </label>
            </fieldset>

            <div class="pixera-modal-foot">
                <UiButton type="button" variant="secondary" :disabled="busy" @click="handleClose">Cancel</UiButton>
                <UiButton type="submit" :loading="busy">Create gallery</UiButton>
            </div>
        </form>
    </dialog>
</template>
