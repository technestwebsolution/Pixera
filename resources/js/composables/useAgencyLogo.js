import { ref } from 'vue';

export function safeAgencyLogoUrl(value, agency, origin) {
    try {
        const url = new URL(value, origin);
        const matchesAgency = url.searchParams.get('agency') === agency;

        return value && url.origin === origin && url.pathname === '/api/v1/agency/logo' && matchesAgency
            ? url.href
            : null;
    } catch { return null; }
}

export function useAgencyLogo({
    fetchImpl = globalThis.fetch,
    origin = globalThis.location?.origin,
    createUrl = blob => URL.createObjectURL(blob),
    revokeUrl = url => URL.revokeObjectURL(url),
} = {}) {
    const src = ref('');
    const loading = ref(false);
    let request = null;
    let epoch = 0;
    let disposed = false;

    function clear() {
        epoch++;
        request?.abort();
        request = null;
        if (src.value) revokeUrl(src.value);
        src.value = '';
        loading.value = false;
    }

    async function load(agency, value) {
        clear();
        const url = safeAgencyLogoUrl(value, agency, origin);
        if (!url || disposed) return;

        const ticket = epoch;
        request = new AbortController();
        loading.value = true;

        try {
            const response = await fetchImpl(url, {
                credentials: 'same-origin',
                signal: request.signal,
                headers: { Accept: 'image/png,image/jpeg,image/webp' },
            });
            const contentType = response.headers.get('content-type') || '';
            if (!response.ok || !/^image\/(png|jpeg|webp)(?:;|$)/i.test(contentType)) return;

            const blob = await response.blob();
            if (ticket !== epoch || disposed || blob.size > 2097152) return;
            src.value = createUrl(blob);
        } catch { /* Missing, unauthorized or failed branding uses neutral initials. */ }
        finally {
            if (ticket === epoch) loading.value = false;
        }
    }

    function dispose() {
        clear();
        disposed = true;
    }

    return { src, loading, load, clear, dispose };
}
