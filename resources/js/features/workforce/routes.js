export const workforcePages = {
    '/crew': { label: 'Big dates', permission: 'crew.view' },
    '/crew/one-day': { label: 'One day', permission: 'crew.view' },
    '/crew/freelancer-requests': { label: 'Freelancer requests', permission: 'crew.requests.view' },
    '/crew/attendance': { label: 'Today', permission: 'attendance.view' },
    '/crew/attendance/month': { label: 'Month', permission: 'attendance.view' },
    '/crew/attendance/leave': { label: 'Leave', permission: 'leave.view' },
    '/crew/attendance/holidays': { label: 'Holidays', permission: 'holidays.view' },
};

export const workforcePermissions = Object.fromEntries(
    Object.entries(workforcePages).map(([path, page]) => [path, page.permission]),
);

export function localDate(timezone) {
    const parts = new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' })
        .formatToParts(new Date());
    return ['year', 'month', 'day'].map(key => parts.find(part => part.type === key).value).join('-');
}

export function addDays(date, amount) {
    const day = new Date(date + 'T00:00:00Z');
    day.setUTCDate(day.getUTCDate() + amount);
    return day.toISOString().slice(0, 10);
}

export function formatDate(date, options = { month: 'short', day: 'numeric', year: 'numeric' }) {
    return new Intl.DateTimeFormat(undefined, { ...options, timeZone: 'UTC' }).format(new Date(date + 'T00:00:00Z'));
}

export function timestamp(value) {
    if (!value) return null;
    const normalized = value.replace(' ', 'T').replace(/([+-]\d{2})$/, '$1:00');
    return new Date(normalized + (/Z$|[+-]\d{2}:?\d{2}$/.test(normalized) ? '' : 'Z'));
}

export function attendanceTime(value, timezone) {
    const date = timestamp(value);
    return date ? new Intl.DateTimeFormat(undefined, { timeZone: timezone, timeStyle: 'short' }).format(date) : '—';
}

export function recordedHours(row) {
    if (!row.checked_out_at) return '—';
    const minutes = Math.floor((timestamp(row.checked_out_at) - timestamp(row.checked_in_at)) / 60000);
    return Math.floor(minutes / 60) + 'h ' + minutes % 60 + 'm';
}
