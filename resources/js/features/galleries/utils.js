export function formatGalleryDate(dateString) {
    if (!dateString) return '';
    const normalized = String(dateString).length === 10 ? `${dateString}T00:00:00` : String(dateString);
    const parsed = new Date(normalized);
    if (Number.isNaN(parsed.getTime())) return String(dateString);
    return new Intl.DateTimeFormat(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    }).format(parsed);
}

export function formatIndexingStatusLabel(status) {
    switch (status) {
        case 'ready': return 'Ready for guest search';
        case 'indexing': return 'Processing photos';
        case 'paused': return 'Indexing paused';
        case 'attention_required': return 'Needs review';
        case 'disabled': return 'Face search off';
        default: return 'Pending setup';
    }
}

export function formatShareModeLabel(mode) {
    switch (mode) {
        case 'full': return 'Full gallery only';
        case 'personalized':
        case 'personalized_only': return 'Find My Photos only';
        default: return 'Find My Photos + Full gallery';
    }
}

export function normalizeShareUrlForBrowser(shareUrl, sharePath = '') {
    if (typeof window === 'undefined' || !window.location?.origin) {
        return shareUrl || '';
    }
    if (shareUrl) {
        try {
            const parsed = new URL(shareUrl, window.location.origin);
            return `${window.location.origin}${parsed.pathname}${parsed.hash}`;
        } catch {
            return shareUrl;
        }
    }
    return sharePath ? `${window.location.origin}${sharePath}` : '';
}

export function buildWhatsAppShareUrl(galleryTitle, shareUrl) {
    const safeTitle = String(galleryTitle || 'Event gallery').trim();
    const message = `Photos from ${safeTitle} are ready on Pixera:\n${shareUrl}`;
    return `https://wa.me/?text=${encodeURIComponent(message)}`;
}

export function isLocalhostOrigin(url) {
    try {
        const parsed = new URL(url, typeof window !== 'undefined' ? window.location.origin : 'http://127.0.0.1');
        return ['127.0.0.1', 'localhost', '[::1]'].includes(parsed.hostname) || parsed.hostname.endsWith('.test');
    } catch {
        return false;
    }
}

const sessionShareLinks = new Map();

export function rememberShareLink(grantId, shareData) {
    if (!grantId || (!shareData?.share_url && !shareData?.share_path)) return;
    sessionShareLinks.set(grantId, shareData);
}

export function getRememberedShareData(grantId) {
    return grantId ? sessionShareLinks.get(grantId) || null : null;
}

export function getRememberedShareUrl(grantId) {
    const entry = getRememberedShareData(grantId);
    if (!entry) return '';
    return normalizeShareUrlForBrowser(entry.share_url, entry.share_path);
}

export function forgetShareLink(grantId) {
    if (grantId) sessionShareLinks.delete(grantId);
}

export function forgetShareLinksForGrants(grants = []) {
    for (const grant of grants) {
        if (grant?.id && grant.status !== 'active') {
            sessionShareLinks.delete(grant.id);
        }
    }
}

export async function copyShareUrlToClipboard(url) {
    if (!url || typeof navigator === 'undefined' || !navigator.clipboard?.writeText) {
        return false;
    }
    try {
        await navigator.clipboard.writeText(url);
        return true;
    } catch {
        return false;
    }
}
