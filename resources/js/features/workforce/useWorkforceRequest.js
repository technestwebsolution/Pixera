import { watch } from 'vue';
import { useRequestState } from '../../composables/useRequestState.js';

export function useWorkforcePage(props, path) {
    const request = (endpoint, method = 'GET', body) => props.api.workforceRequest(endpoint, method, body, props.agency.id);
    const state = useRequestState(() => request(path()));
    watch(path, state.load, { immediate: true });
    return { ...state, request };
}
