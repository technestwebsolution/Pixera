export const sections = ['overview','shoots','crew','deliverables','payments','documents','notes','activity'];
export const blankShoot = timezone => ({ title:'',event_type:'',local_start:'',local_end:'',timezone:timezone||'UTC',venue:'',instructions:'',requirements:[] });
export function canonicalEventPath(path = '') {
    return path.replace(/^\/projects(?=\/|\?|$)/, '/events');
}
export function isEventPath(path = '') {
    return /^\/(?:events|projects)(?:\/[a-z0-9-]+)*(?:\?[^#]*)?$/.test(path);
}
export const eventRoute = page => {
    const url = new URL(canonicalEventPath(page), 'http://pixera.local');
    const parts = url.pathname.split('/').filter(Boolean);
    return { id: parts[1] && parts[1] !== 'calendar' ? parts[1] : null, section: parts[2] || 'overview', calendar:parts[1]==='calendar', url };
};
// Resolve a wall-clock value in an explicit IANA zone; reject DST gaps and ambiguity.
export function zonedTimestamp(value, zone) {
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) throw Error('Enter a complete shoot date and time.');
    const [y,m,d,h,n] = value.match(/\d+/g).map(Number);
    const nominal = Date.UTC(y,m-1,d,h,n);
    const formatter = new Intl.DateTimeFormat('en-CA',{timeZone:zone,year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'});
    const matches=[];
    for (let offset=-14*60;offset<=14*60;offset+=15) {
        const instant=new Date(nominal-offset*60000);
        const p=Object.fromEntries(formatter.formatToParts(instant).map(part=>[part.type,part.value]));
        if (`${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`===value) matches.push(instant.toISOString());
    }
    if (matches.length!==1) throw Error('This local time is missing or ambiguous during a timezone transition. Choose another time.');
    return matches[0];
}
export function shootPayload(row) {
    return {title:row.title,event_type:row.event_type||null,starts_at:row.starts_at||zonedTimestamp(row.local_start,row.timezone),ends_at:row.ends_at||zonedTimestamp(row.local_end,row.timezone),timezone:row.timezone,venue:row.venue||null,instructions:row.instructions||null,requirements:row.requirements||[]};
}
export function localInput(timestamp,zone) {
    if (!timestamp) return '';
    const parts=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:zone,year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date(timestamp)).map(p=>[p.type,p.value]));
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

export function shootOccupiesDay(shoot, day, zone) {
    const start = new Date(shoot.starts_at).getTime();
    const end = new Date(shoot.ends_at).getTime();
    if (!Number.isFinite(start) || !Number.isFinite(end) || end <= start) return false;
    const formatter = new Intl.DateTimeFormat('en-CA', { timeZone: zone || 'UTC', year: 'numeric', month: '2-digit', day: '2-digit' });
    return formatter.format(new Date(start)) <= day && formatter.format(new Date(end - 1)) >= day;
}
