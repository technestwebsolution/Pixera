export function normalizeBrandPreferences(input) {
    return {
        ...input,
        ...(typeof input.whatsapp_phone === 'string' ? { whatsapp_phone: input.whatsapp_phone.replace(/[\s()-]/g, '') || null } : {}),
        ...(typeof input.instagram_username === 'string' ? { instagram_username: input.instagram_username.trim().replace(/^@+/, '') || null } : {}),
    };
}

export function validateBrandPreferences(input) {
    const fields = {};
    const data = normalizeBrandPreferences(input);
    if (data.whatsapp_phone != null && (typeof data.whatsapp_phone !== 'string' || !/^\+[1-9][0-9]{6,14}$/.test(data.whatsapp_phone))) fields.whatsapp_phone = 'Use an international number beginning with + and its country code.';
    if (data.instagram_username != null && (typeof data.instagram_username !== 'string' || !/^[A-Za-z0-9_](?:[A-Za-z0-9_.]{0,28}[A-Za-z0-9_])?$/.test(data.instagram_username) || data.instagram_username.includes('..'))) fields.instagram_username = 'Use a valid Instagram username without a URL.';
    if (data.client_brand_color != null && (typeof data.client_brand_color !== 'string' || !/^#[0-9a-f]{6}$/i.test(data.client_brand_color))) fields.client_brand_color = 'Use a six-digit hexadecimal colour.';
    if (data.short_description != null && (typeof data.short_description !== 'string' || [...data.short_description].length > 160)) fields.short_description = 'Use at most 160 characters.';
    if (data.about_us != null && (typeof data.about_us !== 'string' || [...data.about_us].length > 10000)) fields.about_us = 'Use at most 10,000 characters.';
    return fields;
}

export function validateQuietHours(input) {
    if (input.quiet_hours_enabled !== true) return {};
    const fields = {};
    for (const key of ['quiet_start', 'quiet_end']) {
        if (typeof input[key] !== 'string' || !/^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(input[key])) fields[key] = 'Choose a valid time.';
    }
    if (input.quiet_start === input.quiet_end) fields.quiet_end = 'Choose a different end time.';
    try {
        if (!input.timezone) throw new RangeError();
        new Intl.DateTimeFormat('en', { timeZone: input.timezone });
    } catch { fields.timezone = 'Choose an explicit supported timezone.'; }
    return fields;
}
