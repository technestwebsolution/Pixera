import { financialAmount } from '../payments/paymentsPresentation.js';
import { computed, getCurrentScope, onScopeDispose, ref, watch } from 'vue';

export function useDashboardSummary(props) {
    const finance=ref(null),financeState=ref('unavailable');
    let financeTicket=0,financeController;
    async function loadFinance(selectedPeriod=period.value) {
        const ticket=++financeTicket;financeController?.abort();finance.value=null;
        if(!props.agency?.id||!props.paymentsEnabled||!props.capabilities.includes('payments.view')) {financeState.value='unavailable';return;}
        financeController=new AbortController();financeState.value='loading';
        try{const response=await props.api.paymentsRequest('dashboard?'+new URLSearchParams({period:selectedPeriod}),'GET',undefined,props.agency.id,financeController.signal);if(ticket===financeTicket){finance.value=response.data;financeState.value='ready';}}
        catch{if(ticket===financeTicket)financeState.value='error';}
    }
    const booking = ref(null);
    const clients = ref(null);
    const bookingState = ref('unavailable');
    const clientState = ref('unavailable');
    const period = ref('Monthly');
    let bookingTicket = 0, clientTicket = 0, bookingController, clientController;

    async function loadBookings(selectedPeriod = period.value) {
        period.value = selectedPeriod;
        const ticket = ++bookingTicket;
        bookingController?.abort();
        if (!props.agency?.id || !props.bookingsEnabled || !props.capabilities.includes('projects.view')) {
            booking.value = null;
            bookingState.value = 'unavailable';
            return;
        }
        bookingController = new AbortController();
        bookingState.value = 'loading';
        try {
            const result = await props.api.projectsRequest('dashboard?' + new URLSearchParams({ period: selectedPeriod }), 'GET', undefined, props.agency.id, bookingController.signal);
            if (ticket !== bookingTicket) return;
            booking.value = result.data;
            bookingState.value = 'ready';
        } catch {
            if (ticket !== bookingTicket) return;
            booking.value = null;
            bookingState.value = 'error';
        }
    }

    async function loadClients() {
        const ticket = ++clientTicket;
        clientController?.abort();
        if (!props.agency?.id || !props.clientsEnabled || !props.capabilities.includes('clients.view')) {
            clients.value = null;
            clientState.value = 'unavailable';
            return;
        }
        clientController = new AbortController();
        clientState.value = 'loading';
        try {
            const result = await props.api.clientsRequest('summary', 'GET', undefined, props.agency.id, clientController.signal);
            if (ticket !== clientTicket) return;
            clients.value = result.data.total;
            clientState.value = 'ready';
        } catch {
            if (ticket !== clientTicket) return;
            clients.value = null;
            clientState.value = 'error';
        }
    }

    const stop = watch(() => [props.agency?.id, props.bookingsEnabled, props.clientsEnabled, props.paymentsEnabled, props.capabilities.join('|')], () => {
        booking.value = null;
        clients.value = null;
        void loadBookings();
        void loadClients();
        void loadFinance();
    }, { immediate: true });

    function dispose() {
        stop();
        bookingTicket++;
        clientTicket++;financeTicket++;financeController?.abort();
        bookingController?.abort();
        clientController?.abort();
    }
    if (getCurrentScope()) onScopeDispose(dispose);

    return {
        values: computed(() => ({ shoots: booking.value?.shoots ?? null, clients: clients.value, revenue: finance.value ? financialAmount(finance.value.currencies,'collected_minor',props.agency.currency) : null, pending: finance.value ? financialAmount(finance.value.currencies,'pending_minor',props.agency.currency) : null })),
        states: computed(() => ({ shoots: bookingState.value, clients: clientState.value, revenue: financeState.value, pending: financeState.value })),
        today: computed(() => booking.value?.today ?? null),
        todayState: bookingState,
        loadPeriod: selected => { void loadBookings(selected); void loadFinance(selected); },
        loadBookings,
        dispose,
    };
}
