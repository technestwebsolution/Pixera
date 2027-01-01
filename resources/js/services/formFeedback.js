const guidance = {
    0: 'Check your internet connection and try again.',
    400: 'Review the information you entered and try again.',
    401: 'Sign in again to continue.',
    403: 'You do not have permission for this action. Ask your studio administrator for access.',
    404: 'This item is unavailable. Check the selected studio and return to the list.',
    405: 'Refresh the page to see the actions currently available.',
    409: 'This record has changed. Refresh and review the latest details before saving.',
    413: 'The upload is too large. Choose a smaller file.',
    415: 'This file type is unsupported. Choose a supported format.',
    419: 'Your session expired. Refresh the page and sign in again.',
    422: 'Review the form and check that your selections are still available.',
    429: 'Too many attempts. Wait a moment before trying again.',
};

function useful(message) {
    return typeof message === 'string' && message.trim() &&
        !/^(?:the request could not be completed|request failed|refresh the page and try again|the given data was invalid|server error)\.?$/i.test(message.trim());
}

export function formFeedback(status, payload, method = 'GET') {
    if (status >= 500) {
        const message = method === 'GET'
            ? 'Pixera could not load this information. Try again in a moment.'
            : 'Pixera could not confirm your changes. Check the latest record before submitting again.';
        return { message, fields: {} };
    }

    const fields = {};
    for (const [name, errors] of Object.entries(payload?.errors || {})) {
        const messages = [errors].flat().filter(useful);
        if (messages.length) fields[name] = messages;
    }
    const first = Object.values(fields)[0]?.[0];
    const reason = useful(payload?.message) ? payload.message : guidance[status];
    return { message: first || reason || 'Refresh the page. If this continues, contact your studio administrator.', fields };
}
