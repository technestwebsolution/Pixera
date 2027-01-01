import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { createLeadsApi } from '../api/leadsApi.js';
import { leadRequestKey } from '../format.js';

export function useLeadsWorkspace(props, emit) {
const api = createLeadsApi(props.api, props.agency.id);
const data = ref(null), summary = ref(null), loading = ref(false), error = ref(''), fields = ref({});
const saving = ref(false), options = ref(null), drawer = ref(false), editing = ref(null), formDirty = ref(false), duplicates = ref(null);
const action = ref(null), actionLead = ref(null), actionFollow = ref(null), actionStage = ref(''), actionReason = ref(''), actionDate = ref(''), actionTime = ref('');
const conversion = ref({});
const needsClient = computed(() => props.capabilities.includes('clients.view') && (
    action.value === 'convert' || (action.value === 'stage' && actionStage.value === 'won' && !actionLead.value?.client_id)
));
const notice = ref(''), search = ref('');
let disposed = false;
let generation = 0, timer, optionsPending, controller;
const createKey = ref('');
const path = computed(() => props.page.split('?')[0]);
const query = computed(() => {
    const values = Object.fromEntries(new URLSearchParams(props.page.split('?')[1] || ''));
    if (values.stage === 'contacted') values.stage = 'new';
    if (!values.page) delete values.page;
    return values;
});
const detail = computed(() => /^\/leads\/[0-9a-f-]{36}$/.test(path.value));
const follows = computed(() => path.value === '/leads/follow-ups');
const view = computed(() => query.value.view === 'table' ? 'table' : 'board');
const can = key => props.capabilities.includes('leads.' + key);
function navigateQuery(changes, replace = false) {
    const next = replace ? changes : { ...query.value, ...changes };
    const filtered = Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '' && value != null && value !== false));
    emit('navigate', path.value + (Object.keys(filtered).length ? '?' + new URLSearchParams(Object.fromEntries(Object.entries(filtered).map(([key, value]) => [key, typeof value === 'boolean' ? Number(value) : value]))) : ''));
}
function filters() { const value = { ...query.value }; delete value.view; return value; }
async function load() {
    const current = ++generation;
    controller?.abort(); controller = new AbortController();
    loading.value = true; error.value = ''; data.value = null; summary.value = null;
    try {
        const parameters = new URLSearchParams(filters()).toString();
        const endpoint = detail.value ? path.value.slice(7) : follows.value ? 'follow-ups' : view.value === 'board' ? 'board' : '';
        const results = await Promise.all([
            api(endpoint + (parameters ? '?' + parameters : ''), 'GET', undefined, controller.signal),
            detail.value ? Promise.resolve(null) : api('summary', 'GET', undefined, controller.signal),
        ]);
        if (current !== generation) return;
        data.value = results[0].data;
        if (results[1]) summary.value = results[1].data;
    } catch (failure) { if (current === generation) error.value = failure.message; }
    finally { if (current === generation) loading.value = false; }
}
async function lookups(page = 1) {
    if (optionsPending) return optionsPending;
    const current = generation;
    optionsPending = api('options?lookup_page=' + page).then(result => {
        if (current !== generation || disposed) return;
        const next = result.data;
        for (const key of ['sources', 'members']) {
            if (!next[key]) continue;
            const rows = [...(options.value?.[key]?.data || []), ...next[key].data];
            next[key].data = [...new Map(rows.map(row => [row.id, row])).values()];
        }
        options.value = next;
    })
        .catch(failure => { error.value = failure.message; }).finally(() => { optionsPending = null; });
    return optionsPending;
}
async function openForm(lead = null) {
    if (disposed) return;
    error.value = ''; editing.value = lead; fields.value = {}; duplicates.value = null; createKey.value = leadRequestKey();
    await lookups();
    if (!disposed && options.value) { formDirty.value = false; drawer.value = true; }
}
function closeForm() {
    if (saving.value || (formDirty.value && !window.confirm('Discard unsaved lead changes?'))) return;
    drawer.value = false; formDirty.value = false; error.value = ''; emit('dirty', false);
}
function dirty(value) { formDirty.value = value; emit('dirty', value); }
async function saveForm(input, reviewed = false) {
    if (saving.value || disposed) return;
    const operationGeneration = generation;
    saving.value = true; fields.value = {}; error.value = '';
    try {
        if (!editing.value && !reviewed) {
            const response = await api('duplicates?' + new URLSearchParams(Object.fromEntries(['phone','email'].filter(key => input[key]).map(key => [key, input[key]]))));
            if (disposed || operationGeneration !== generation) return;
            if (response.data.length) { duplicates.value = { rows: response.data, input }; return; }
        }
        const body = editing.value ? { ...input, expected_revision: editing.value.revision } : { ...input, request_key: createKey.value };
        await api(editing.value?.id || '', editing.value ? 'PATCH' : 'POST', body);
        if (disposed || operationGeneration !== generation) return;
        drawer.value = false; formDirty.value = false; emit('dirty', false);
        notice.value = editing.value ? 'Lead saved.' : 'Lead created.'; await load();
    } catch (failure) {
        if (disposed || operationGeneration !== generation) return;
        error.value = failure.message;
        fields.value = failure.fields || {};
    }
    finally { saving.value = false; }
}
function openAction(operation, lead, followId = null, stage = '') {
    conversion.value = {}; action.value = operation; actionLead.value = lead; actionFollow.value = followId;
    actionStage.value = stage || lead.stage; actionReason.value = ''; actionDate.value = lead.follow_date || ''; actionTime.value = lead.follow_time?.slice(0, 5) || '';
    fields.value = {}; error.value = '';
}
async function commitAction() {
    if (saving.value || disposed) return;
    const operationGeneration = generation;
    error.value = '';
    fields.value = {};
    const lead = actionLead.value, operation = action.value;
    const input = { expected_revision: lead.revision };
    let endpoint = lead.id;
    if (operation === 'convert') {
        endpoint += '/convert'; Object.assign(input, conversion.value);
    } else if (operation === 'stage') {
        if (needsClient.value) {
            endpoint += '/convert';
            Object.assign(input, conversion.value, { reason: actionReason.value || null });
        }
        else { endpoint += '/stage'; input.stage = actionStage.value; input.reason = actionReason.value || null; }
    }
    else if (operation === 'note') { endpoint += '/notes'; input.message = actionReason.value; }
    else if (operation === 'schedule') { endpoint += '/follow-ups'; input.due_date = actionDate.value; input.due_time = actionTime.value || null; }
    else if (['reschedule','complete','cancel'].includes(operation)) {
        endpoint += '/follow-ups/' + actionFollow.value + (operation === 'reschedule' ? '' : '/' + operation);
        if (operation === 'reschedule') { input.due_date = actionDate.value; input.due_time = actionTime.value || null; }
        else input.completion_note = actionReason.value || null;
    } else endpoint += '/' + operation;
    saving.value = true;
    try {
        await api(endpoint, endpoint.endsWith('/convert') ? 'POST' : ['stage','reschedule'].includes(operation) ? 'PATCH' : 'POST', input);
        if (disposed || operationGeneration !== generation) return;
        action.value = null; notice.value = 'Lead updated.'; await load();
    } catch (failure) {
        if (disposed || operationGeneration !== generation) return;
        error.value = failure.message;
        fields.value = failure.fields || {};
    }
    finally { saving.value = false; }
}
function openLead(lead) { emit('navigate', '/leads/' + lead.id); }
function move(id, stage) {
    const lead = Object.values(data.value.columns).flatMap(column => column.data).find(row => row.id === id);
    if (lead && lead.stage !== stage) openAction('stage', lead, null, stage);
}
async function more(stage, page) {
    if (loading.value || saving.value) return;
    loading.value = true;
    const ticket = generation;
    try {
        const result = await api('?' + new URLSearchParams({ ...filters(), stage, page }));
        if (ticket !== generation) return;
        const previous = data.value.columns[stage].data;
        data.value.columns[stage] = { ...data.value.columns[stage], ...result.data, data: [...previous, ...result.data.data] };
    } catch (failure) { if (ticket === generation) error.value = failure.message; }
    finally { if (ticket === generation) loading.value = false; }
}
watch(actionStage, () => {
    conversion.value = {};
    error.value = '';
    fields.value = {};
}, { flush: 'sync' });
watch(conversion, () => {
    if (!needsClient.value) return;
    error.value = '';
    fields.value = {};
}, { flush: 'sync' });
watch(action, value => {
    if (!value) error.value = '';
}, { flush: 'sync' });
watch(() => props.page, () => { clearTimeout(timer); search.value = query.value.search || ''; load(); }, { immediate: true });
watch(search, value => { clearTimeout(timer); if (value !== (query.value.search || '')) timer = setTimeout(() => navigateQuery({ search: value, page: 1 }), 300); });
const beforeUnload = event => { if (formDirty.value) { event.preventDefault(); event.returnValue = ''; } };
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => { disposed = true; window.removeEventListener('beforeunload', beforeUnload); generation++; clearTimeout(timer); controller?.abort(); emit('dirty', false); });

return { needsClient, conversion, data, summary, loading, error, fields, saving, options, drawer, editing, formDirty, duplicates, action, actionLead, actionStage, actionReason, actionDate, actionTime, notice, search, path, query, detail, follows, view, can, navigateQuery, load, lookups, openForm, closeForm, dirty, saveForm, openAction, commitAction, openLead, move, more, createKey };
}
