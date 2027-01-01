export function formFeedback(status, payload) {
    if (status >= 500) return { message: 'Pixera is temporarily unavailable. Try again shortly.', fields: {} };

    const fields = payload?.errors || {};
    const first = Object.values(fields).flat().find(value => typeof value === 'string' && value.trim());
    return { message: first || payload?.message || 'Refresh the page and try again.', fields };
}
