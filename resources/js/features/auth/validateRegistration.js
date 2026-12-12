import { validateSignIn } from './validateSignIn.js';
import { validateEstablishedPassword } from './validatePassword.js';

export function validateRegistration(input) {
    const errors = {};
    for (const [key, label] of [['full_name', 'full name'], ['agency_name', 'studio name']]) {
        if (!input[key].trim()) errors[key] = `Enter your ${label}.`;
        else if (input[key].length > 160) errors[key] = 'Use no more than 160 characters.';
    }
    const credentials = validateSignIn(input.email, input.password);
    if (credentials.email) errors.email = credentials.email;
    if (input.email.length > 254) errors.email = 'Use no more than 254 characters.';
    if (!input.phone.trim()) errors.phone = 'Enter your phone number.';
    else if (input.phone.length > 32) errors.phone = 'Use no more than 32 characters.';
    else if (!/^\+?(?=[0-9 ().-]*[0-9])[0-9 ().-]+$/.test(input.phone)) errors.phone = 'Enter a valid phone number.';
    Object.assign(errors, validateEstablishedPassword(input.password, input.password_confirmation));
    return errors;
}
