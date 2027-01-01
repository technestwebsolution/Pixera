export function localDate(timezone = 'UTC', instant = new Date()) {
    const parts = new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' })
        .formatToParts(instant);
    return ['year', 'month', 'day'].map(key => parts.find(part => part.type === key).value).join('-');
}
