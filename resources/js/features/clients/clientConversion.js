export function canCreateClient(capabilities = []) {
    return ['clients.view', 'clients.create', 'leads.view', 'leads.change-stage']
        .every(permission => capabilities.includes(permission));
}

export function clientContact(row, suggestion) {
    return {
        name: row?.name || '',
        phone: row?.phone || suggestion?.phone || '',
        city: row?.city || '',
        email: row?.email || suggestion?.email || '',
        notes: row?.notes || '',
    };
}

export function clientInput(contact, existing, lead) {
    if (!existing && (!lead?.id || !lead.revision)) return null;
    const input = Object.fromEntries(Object.entries(contact).map(([key, value]) => [key, value.trim() || null]));
    if (existing) return input;
    return { ...input, lead_id: lead.id, expected_revision: lead.revision };
}

export function clientContactQuery(input) {
    const query = new URLSearchParams();
    if (input.phone) query.set('phone', input.phone.replace(/[ ().-]/g, ''));
    if (input.email) query.set('email', input.email.toLowerCase());
    return query.toString();
}
