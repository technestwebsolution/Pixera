export const stages = ['new', 'contacted', 'meeting', 'quoted', 'won', 'lost'];
export const label = value => value ? value.replaceAll('_', ' ').replace(/^./, character => character.toUpperCase()) : '—';
export const leadPath = path => /^\/leads(?:\/(?:follow-ups|[0-9a-f-]{36}))?(?:\?[^#]*)?$/.test(path || '');
export function amount(value) {
    return value == null ? '—' : '₹' + value;
}
export function minorAmount(value) {
    if (value == null) return '—';
    const digits = String(value).padStart(3, '0');
    return '₹' + digits.slice(0, -2) + '.' + digits.slice(-2);
}
export function followStatus(date, today) {
    if (!date) return 'Not scheduled';
    return date < today ? 'Overdue' : date === today ? 'Due today' : 'Upcoming';
}
export { createRequestKey as leadRequestKey } from '../../services/requestKey.js';
