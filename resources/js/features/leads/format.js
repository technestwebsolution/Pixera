export const stages = ['new', 'contacted', 'meeting', 'quoted', 'won', 'lost'];
export const label = value => value ? value.replaceAll('_', ' ').replace(/^./, character => character.toUpperCase()) : '—';
export const leadPath = path => /^\/leads(?:\/(?:follow-ups|[0-9a-f-]{36}))?(?:\?[^#]*)?$/.test(path || '');
export function amount(value, currency) {
    return value == null ? '—' : currency + ' ' + value;
}
export function minorAmount(value, currency) {
    if (value == null) return '—';
    if (currency === 'JPY') return amount(String(value), currency);
    const digits = String(value).padStart(3, '0');
    return amount(digits.slice(0, -2) + '.' + digits.slice(-2), currency);
}
export function followStatus(date, today) {
    if (!date) return 'Not scheduled';
    return date < today ? 'Overdue' : date === today ? 'Due today' : 'Upcoming';
}
export function leadRequestKey(random = globalThis.crypto) {
    if (typeof random.randomUUID === 'function') return random.randomUUID();
    const bytes = random.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
