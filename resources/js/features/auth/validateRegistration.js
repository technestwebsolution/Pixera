import { validateSignIn } from './validateSignIn.js';

export function validateRegistration(input) {
    const errors = {};
    for (const [key, label] of [['full_name', 'full name'], ['agency_name', 'studio name']]) {
        if (!input[key].trim()) errors[key] = `Enter your ${label}.`;
        else if (input[key].length > 160) errors[key] = 'Use no more than 160 characters.';
    }
    const credentials = validateSignIn(input.email, input.password);
    if (credentials.email) errors.email = credentials.email;
    if (input.email.length > 254) errors.email = 'Use no more than 254 characters.';
    if (input.phone.length > 32) errors.phone = 'Use no more than 32 characters.';
    if (!input.password.trim() || Array.from(input.password).length < 12) errors.password = 'Use at least 12 characters.';
    else if (new TextEncoder().encode(input.password).length > 72) errors.password = 'Use no more than 72 bytes.';
    if (input.password_confirmation !== input.password || !input.password_confirmation) errors.password_confirmation = 'Passwords must match.';
    return errors;
}
