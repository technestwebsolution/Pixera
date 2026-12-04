import { computed, getCurrentScope, onScopeDispose, ref, toRaw, watch } from 'vue';

const copy = value => structuredClone(toRaw(value));

// State and transport only: the approved visual form will compose this after references arrive.
export function useSettingsForm({ agency, load: read, save: write, editableFields = [] }) {
    const draft = ref({});
    const original = ref({});
    const revision = ref(0);
    const loading = ref(false);
    const saving = ref(false);
    const loaded = ref(false);
    const stale = ref(false);
    const error = ref('');
    const fields = ref({});
    let generation = 0;
    let readPromise = null;
    let writePromise = null;
    const dirty = computed(() => JSON.stringify(draft.value) !== JSON.stringify(original.value));

    function reset() {
        generation++;
        readPromise = writePromise = null;
        draft.value = original.value = {};
        revision.value = 0;
        loaded.value = loading.value = saving.value = stale.value = false;
        error.value = '';
        fields.value = {};
    }
    function apply(result) {
        const version = result.data.revision ?? 0;
        const values = Object.fromEntries(editableFields.filter(key => Object.hasOwn(result.data, key)).map(key => [key, result.data[key]]));
        revision.value = version;
        draft.value = copy(values);
        original.value = copy(values);
        loaded.value = true;
    }
    function failure(reason) {
        error.value = reason.message || 'Settings could not be saved. Please try again.';
        fields.value = reason.fields || {};
        stale.value = reason.status === 409;
    }
    function load() {
        if (readPromise) return readPromise;
        const scope = agency();
        if (!scope) return Promise.resolve(false);
        const current = generation;
        loading.value = true;
        error.value = '';
        const pending = Promise.resolve().then(() => current === generation && scope === agency() ? read(scope) : null).then(result => {
            if (!result || current !== generation || scope !== agency()) return false;
            apply(result);
            stale.value = false;
            return true;
        }).catch(reason => {
            if (current === generation && scope === agency()) failure(reason);
            return false;
        }).finally(() => {
            if (current === generation) { loading.value = false; readPromise = null; }
        });
        readPromise = pending;
        return pending;
    }
    function save() {
        if (writePromise) return writePromise;
        if (!loaded.value || loading.value || stale.value || !dirty.value || !agency()) return Promise.resolve(false);
        const scope = agency();
        const current = generation;
        const input = Object.fromEntries(editableFields.filter(key => Object.hasOwn(draft.value, key)).map(key => [key, copy(draft.value[key])]));
        saving.value = true;
        fields.value = {};
        error.value = '';
        const pending = Promise.resolve().then(() => current === generation && scope === agency() ? write({ ...input, expected_revision: revision.value }, scope) : null).then(result => {
            if (current !== generation || scope !== agency()) return false;
            const edited = JSON.stringify(draft.value) !== JSON.stringify(input);
            const latest = edited ? copy(draft.value) : null;
            apply(result);
            if (edited) draft.value = latest;
            return true;
        }).catch(reason => {
            if (current === generation && scope === agency()) failure(reason);
            return false;
        }).finally(() => {
            if (current === generation) { saving.value = false; writePromise = null; }
        });
        writePromise = pending;
        return pending;
    }
    const stop = watch(agency, reset, { flush: 'sync' });
    function dispose() { stop(); reset(); }
    if (getCurrentScope()) onScopeDispose(dispose);
    return { draft, original, revision, loading, saving, loaded, stale, error, fields, dirty, load, save, reset, dispose };
}
