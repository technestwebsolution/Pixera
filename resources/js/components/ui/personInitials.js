export function initials(label = '') {
    const words = (typeof label === 'string' ? label : '').match(/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*/gu) || [];

    return words.slice(0, 2).map(word => Array.from(word)[0]).join('').toLocaleUpperCase() || '—';
}
