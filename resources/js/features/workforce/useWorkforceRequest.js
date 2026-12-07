import { onBeforeUnmount, ref, shallowRef, watch } from 'vue';

export function useWorkforceRequest(fetchData) {
    const data = shallowRef(null);
    const error = ref('');
    const fields = ref({});
    const loading = ref(false);
    const saving = ref(false);
    let ticket = 0;

    async function load() {
        const current = ++ticket;
        loading.value = true;
        data.value = null;
        error.value = '';
        try {
            const response = await fetchData();
            if (current === ticket) data.value = response.data;
        } catch (failure) {
            if (current === ticket) error.value = failure.message;
        } finally {
            if (current === ticket) loading.value = false;
        }
    }

    async function save(mutate, done = () => {}) {
        if (saving.value || loading.value) return;
        const current = ticket;
        saving.value = true;
        error.value = '';
        fields.value = {};
        try {
            await mutate();
            if (current !== ticket) return;
            done();
            await load();
        } catch (failure) {
            if (current !== ticket) return;
            error.value = failure.message;
            fields.value = failure.fields || {};
        } finally {
            saving.value = false;
        }
    }

    onBeforeUnmount(() => { ticket++; });
    return { data, error, fields, loading, saving, load, save };
}

export function useWorkforcePage(props, path) {
    const request = (endpoint, method = 'GET', body) => props.api.workforceRequest(endpoint, method, body, props.agency.id);
    const state = useWorkforceRequest(() => request(path()));
    watch(path, state.load, { immediate: true });
    return { ...state, request };
}
