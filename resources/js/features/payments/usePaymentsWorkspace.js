import { computed, onScopeDispose, ref, watch } from 'vue';
import { paymentSection } from './paymentsPresentation.js';

export function usePaymentsWorkspace(props) {
    const fields = ref({}), data = ref(null), loading = ref(false), error = ref('');
    const drawer = ref(false), selectedEvent = ref(''), selectedClient = ref('');
    const search = ref(''), from = ref(''), to = ref(''), cutoff = ref(''), method = ref('');
    const section = computed(() => paymentSection(props.page));
    const history = computed(() => ['all', 'receipts'].includes(section.value));
    const can = permission => props.enabled && props.capabilities.includes('payments.' + permission);
    let ticket = 0, controller, timer;

    function paymentQuery(page) {
        const route = new URL(props.page, 'http://pixera.local').searchParams;
        const query = new URLSearchParams({ section: section.value, page });
        const filters = {
            search: search.value,
            client_id: route.get('client_id'),
            event_id: route.get('event_id'),
            ...(history.value ? { from: from.value, to: to.value, method: method.value } : { cutoff: cutoff.value }),
        };
        for (const [key, value] of Object.entries(filters)) {
            if (value) query.set(key, value);
        }
        return query;
    }

    async function load(page = 1) {
        clearTimeout(timer);
        controller?.abort();
        const id = ++ticket;
        fields.value = {};
        data.value = null;
        error.value = '';
        loading.value = false;
        if (!props.agency?.id || !can('view')) return;
        if (section.value === 'receipts' && !can('receipts')) {
            error.value = 'Receipt access requires permission.';
            return;
        }

        loading.value = true;
        controller = new AbortController();
        try {
            const response = await props.api.paymentsRequest('?' + paymentQuery(page), 'GET', undefined, props.agency.id, controller.signal);
            if (id === ticket) data.value = response.data;
        } catch (failure) {
            if (id !== ticket) return;
            error.value = failure.message;
            fields.value = failure.fields || {};
        } finally {
            if (id === ticket) loading.value = false;
        }
    }

    function open(row = null) {
        selectedEvent.value = row?.event_id || '';
        selectedClient.value = row?.client_id || '';
        drawer.value = true;
    }

    function scheduleLoad(delay) {
        clearTimeout(timer);
        timer = setTimeout(() => load(), delay);
    }

    watch(() => [props.page, props.agency?.id, props.enabled], () => {
        void load();
        const query = new URL(props.page, 'http://pixera.local').searchParams;
        if (query.get('new') === '1' && can('record')) open();
    }, { immediate: true });
    watch([from, to, cutoff, method], () => scheduleLoad(150), { flush: 'sync' });
    watch(search, () => scheduleLoad(300), { flush: 'sync' });
    onScopeDispose(() => {
        ticket++;
        controller?.abort();
        clearTimeout(timer);
    });

    return {
        history, fields, data, loading, error, drawer, selectedEvent, selectedClient,
        search, from, to, cutoff, method, section, can, load, open,
    };
}
