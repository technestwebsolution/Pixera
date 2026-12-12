<script setup>
import {ref} from 'vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiFileUpload from '../../../components/ui/UiFileUpload.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import {createRequestKey} from '../../../services/requestKey.js';

const props = defineProps({galleryApi: Object, galleryId: String, agencyId: String});
const emit = defineEmits(['uploaded']);
const rows = ref([]);
const busy = ref(false);
const error = ref('');

function choose(files) {
    if (busy.value) return;
    rows.value = Array.from(files || [], file => ({
        file, key: createRequestKey(), status: 'Ready', error: '',
    }));
    error.value = '';
}

async function uploadRow(row) {
    if (row.status === 'Uploaded') return;
    if (!['image/jpeg', 'image/png'].includes(row.file.type) || row.file.size > 10 * 1024 * 1024) {
        row.status = 'Needs attention';
        row.error = 'Choose a JPG or PNG up to 10 MB.';
        return;
    }
    row.status = 'Uploading';
    row.error = '';
    const body = new FormData();
    body.append('file', row.file);
    body.append('request_key', row.key);
    try {
        await props.galleryApi.uploadLocal(props.galleryId, body, {agencyId: props.agencyId});
        row.status = 'Uploaded';
    } catch (failure) {
        row.status = 'Needs attention';
        row.error = failure.message;
    }
}

async function upload() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        for (const row of rows.value) await uploadRow(row);
        if (rows.value.length && rows.value.every(row => row.status === 'Uploaded')) emit('uploaded');
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="settings-form">
        <UiFileUpload label="Add private photographs (JPG or PNG, up to 10 MB each)" accept="image/jpeg,image/png" multiple :disabled="busy" @select="choose" />
        <UiRequestState :error="error" />
        <ul v-if="rows.length" aria-live="polite">
            <li v-for="row in rows" :key="row.key">
                {{ row.file.name }} · {{ row.status }}
                <p v-if="row.error" class="field-error">{{ row.error }}</p>
            </li>
        </ul>
        <UiButton v-if="rows.some(row => row.status !== 'Uploaded')" :loading="busy" @click="upload">
            Upload selected photographs
        </UiButton>
    </div>
</template>
