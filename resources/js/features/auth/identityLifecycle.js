export { validateEstablishedPassword } from './validatePassword.js';
export const lifecyclePaths = ['/forgot-password','/reset-password','/activate','/accept-invitation','/verify-email'];
export function isLifecyclePath(path) { return lifecyclePaths.includes(path) || /^\/verify-email\/[1-9]\d*\/[a-f0-9]{40}$/.test(path); }
export function lifecycleMode(path) { return path.startsWith('/verify-email') ? 'verify-email' : path.slice(1); }
export function takeLifecycleProof(location, history) {
    const proof = { token:'', invitation_id:'', email:'', verification_url:'', hasFragment:!!location.hash, valid:false };
    if (!isLifecyclePath(location.pathname)) return proof;
    const values = new URLSearchParams((location.hash || '').slice(1));
    history.replaceState(null,'',location.pathname);
    const mode = lifecycleMode(location.pathname);
    if (mode === 'reset-password') {
        proof.email = values.get('email') || ''; proof.token = values.get('token') || '';
        proof.valid = /^[a-f0-9]{64}$/.test(proof.token) && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(proof.email);
    } else if (mode === 'activate' || mode === 'accept-invitation') {
        proof.invitation_id = values.get('invitation') || ''; proof.token = values.get('token') || '';
        proof.valid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(proof.invitation_id) && /^[a-f0-9]{64}$/.test(proof.token);
    } else if (mode === 'verify-email') {
        proof.verification_url = values.get('verification') || '';
        proof.valid = proof.verification_url.length <= 4096 && /^\/verify-email\/[1-9]\d*\/[a-f0-9]{40}\?/.test(proof.verification_url);
    }
    return proof;
}
export function deliveryDescription(status) {
    return { simulated:'Simulated — no email or identity proof', pending:'Awaiting transport processing', transport_accepted:'Accepted by SMTP — recipient delivery is unconfirmed', failed:'Transport failed or outcome unknown' }[status] || 'Delivery is not confirmed';
}
