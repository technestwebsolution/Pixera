export function validateSignIn(email, password) {
    let emailError = '';

    if (!email.trim()) {
        emailError = 'Enter your email address.';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) {
        emailError = 'Enter a valid email address.';
    }

    return {
        email: emailError,
        password: password.length === 0 ? 'Enter your password.' : '',
    };
}
