export function validateEstablishedPassword(password, confirmation) {
    const errors = {};
    if (!password.trim() || Array.from(password).length < 12) errors.password = 'Use at least 12 characters.';
    else if (new TextEncoder().encode(password).length > 72) errors.password = 'Use no more than 72 bytes.';
    if (confirmation !== password || !confirmation) errors.password_confirmation = 'Passwords must match.';
    return errors;
}
