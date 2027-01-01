import assert from 'node:assert/strict';
import { test } from 'node:test';
import { ref } from 'vue';
import { settingsTabs, settingsNavigation, settingsTabForPath } from '../../resources/js/features/settings/settingsCatalog.js';
import { createSettingsApi } from '../../resources/js/features/settings/api/settingsApi.js';
import { useSettingsForm } from '../../resources/js/features/settings/composables/useSettingsForm.js';
import { normalizeBrandPreferences, validateBrandPreferences, validateQuietHours } from '../../resources/js/features/settings/settingsValidation.js';
import { loadLocalPreview, watermarkMarks, renderWatermarkPreview } from '../../resources/js/features/settings/watermarkPreview.js';
import { createIdentityApi } from '../../resources/js/services/identityApi.js';

const json = body => new Response(JSON.stringify(body), { headers: { 'Content-Type': 'application/json' } });
const deferred = () => { let resolve; let reject; const promise = new Promise((a, b) => { resolve = a; reject = b; }); return { promise, resolve, reject }; };
const tick = () => new Promise(resolve => queueMicrotask(resolve));

test('Settings catalog preserves eleven approved labels, order and legacy alias without granting permissions', () => {
    assert.deepEqual(settingsTabs.map(tab => tab.label), ['Studio', 'Plan', 'Invite a Studio', 'People', 'Notifications', 'Watermark', 'Lists', 'Google Drive', 'Excel Import', 'AI Assistant', 'Activity Log']);
    assert.equal(settingsTabForPath('/settings/agency').key, 'studio');
    assert.equal(settingsTabForPath('/settings/unknown'), null);
    const entries = settingsNavigation(['employees.view']);
    assert.equal(entries.find(tab => tab.key === 'people').visible, true);
    assert.equal(entries.find(tab => tab.key === 'studio').visible, false);
    assert.equal(entries.find(tab => tab.key === 'notifications').visible, true);
});

test('disabled Settings transport performs no API calls', async () => {
    let calls = 0;
    const api = createSettingsApi({ settingsRequest: () => { calls++; } }, { agency: 'synthetic-studio' });
    await assert.rejects(api.brand(), error => error.status === 503);
    assert.equal(calls, 0);
});

test('only explicitly requested tabs load and list filters are encoded', async () => {
    const calls = [];
    const api = createSettingsApi({ settingsRequest: (...args) => { calls.push(args); return Promise.resolve({ data: [] }); } }, { enabled: true, agency: 'synthetic-studio' });
    assert.equal(calls.length, 0);
    await api.notifications();
    assert.deepEqual(calls[0], ['notifications', 'GET', undefined, 'synthetic-studio', 'json']);
    await api.list('teams', { search: 'Photo & Video', page: 2 });
    assert.equal(calls[1][0], 'lists/teams?search=Photo+%26+Video&page=2');
    assert.throws(() => api.list('../users'), error => error.status === 400);
});

test('first-party transport preserves a captured stale agency header for server rejection', async () => {
    const calls = [];
    const api = createIdentityApi({ enabled: true, cookie: () => 'XSRF-TOKEN=synthetic', fetchImpl: async (path, options) => {
        calls.push({ path, options });
        if (path === '/sanctum/csrf-cookie') return new Response(null, { status: 204 });
        if (path === '/api/v1/me') return json({ data: { context: { agency_id: 'current-studio' } } });
        return json({ data: {} });
    } });
    await api.me();
    await api.settingsRequest('studio', 'PATCH', { expected_revision: 1 }, 'previous-studio');
    assert.equal(calls.at(-1).options.headers['X-Pixera-Agency'], 'previous-studio');
    assert.equal(calls.at(-1).options.headers['X-XSRF-TOKEN'], 'synthetic');
    assert.equal(calls.at(-1).options.credentials, 'same-origin');
    assert.throws(() => api.settingsRequest('../../users', 'GET', undefined, 'synthetic'), error => error.status === 400);
});

test('Settings requests capture explicit scope before a later agency switch', async () => {
    let current = 'new-studio';
    const calls = [];
    const api = createSettingsApi({ settingsRequest: (...args) => { calls.push(args); return Promise.resolve({}); } }, { enabled: true, agency: () => current });
    await api.saveBrand({ expected_revision: 1 }, 'old-studio');
    assert.equal(calls[0][3], 'old-studio');
    current = null;
    await assert.rejects(api.brand(), error => error.status === 409);
});

test('form loads deduplicate and only editable response fields become a draft', async () => {
    const pending = deferred();
    const scope = ref('studio-a');
    let reads = 0;
    const form = useSettingsForm({ agency: () => scope.value, editableFields: ['short_description'], load: () => { reads++; return pending.promise; }, save: async () => ({}) });
    const one = form.load();
    assert.equal(form.load(), one);
    await tick();
    assert.equal(reads, 1);
    pending.resolve({ data: { short_description: 'Current', revision: 4, agency_id: 'studio-a', publication_available: false } });
    assert.equal(await one, true);
    assert.deepEqual(form.draft.value, { short_description: 'Current' });
    assert.equal(form.dirty.value, false);
    form.dispose();
});

test('duplicate saves issue one mutation with expected revision and captured agency', async () => {
    const pending = deferred();
    const sent = [];
    const form = useSettingsForm({ agency: () => 'studio-a', editableFields: ['short_description'], load: async () => ({ data: { short_description: 'Old', revision: 2 } }), save: (input, scope) => { sent.push({ input, scope }); return pending.promise; } });
    await form.load();
    form.draft.value.short_description = 'New';
    const first = form.save();
    assert.equal(form.save(), first);
    await tick();
    assert.deepEqual(sent, [{ input: { short_description: 'New', expected_revision: 2 }, scope: 'studio-a' }]);
    pending.resolve({ data: { short_description: 'New', revision: 3 } });
    assert.equal(await first, true);
    assert.equal(form.dirty.value, false);
    form.dispose();
});

test('recoverable errors retain the draft and field messages while conflicts prevent blind retry', async () => {
    let attempts = 0;
    const form = useSettingsForm({ agency: () => 'studio-a', editableFields: ['short_description'], load: async () => ({ data: { short_description: 'Old', revision: 1 } }), save: async () => { attempts++; throw { status: 409, message: 'Reload settings', fields: { short_description: ['Conflict'] } }; } });
    await form.load();
    form.draft.value.short_description = 'Unsaved';
    assert.equal(await form.save(), false);
    assert.equal(form.draft.value.short_description, 'Unsaved');
    assert.deepEqual(form.fields.value, { short_description: ['Conflict'] });
    assert.equal(form.stale.value, true);
    assert.equal(await form.save(), false);
    assert.equal(attempts, 1);
    form.dispose();
});

test('a stale in-flight read cannot populate a newly selected agency', async () => {
    const pending = deferred();
    const scope = ref('studio-a');
    const form = useSettingsForm({ agency: () => scope.value, editableFields: ['name'], load: () => pending.promise, save: async () => ({}) });
    const loading = form.load();
    await tick();
    scope.value = 'studio-b';
    pending.resolve({ data: { name: 'Old agency', revision: 1 } });
    assert.equal(await loading, false);
    assert.deepEqual(form.draft.value, {});
    assert.equal(form.loaded.value, false);
    form.dispose();
});

test('an agency switch before save dispatch cancels the obsolete mutation', async () => {
    const scope = ref('studio-a');
    let writes = 0;
    const form = useSettingsForm({ agency: () => scope.value, editableFields: ['name'], load: async () => ({ data: { name: 'Old', revision: 1 } }), save: async () => { writes++; return {}; } });
    await form.load();
    form.draft.value.name = 'Unsaved';
    const result = form.save();
    scope.value = 'studio-b';
    assert.equal(await result, false);
    assert.equal(writes, 0);
    form.dispose();
});

test('edits made while a save is pending survive its response with the new revision', async () => {
    const pending = deferred();
    const form = useSettingsForm({ agency: () => 'studio-a', editableFields: ['name'], load: async () => ({ data: { name: 'Old', revision: 1 } }), save: () => pending.promise });
    await form.load();
    form.draft.value.name = 'Submitted';
    const save = form.save();
    await tick();
    form.draft.value.name = 'More edits';
    pending.resolve({ data: { name: 'Submitted', revision: 2 } });
    await save;
    assert.equal(form.draft.value.name, 'More edits');
    assert.equal(form.revision.value, 2);
    assert.equal(form.dirty.value, true);
    form.dispose();
});

test('international phones, Instagram names and branding limits validate without country inference', () => {
    const input = normalizeBrandPreferences({ whatsapp_phone: '+44 (7700) 900123', instagram_username: '@synthetic.studio' });
    assert.deepEqual(input, { whatsapp_phone: '+447700900123', instagram_username: 'synthetic.studio' });
    assert.deepEqual(validateBrandPreferences({ ...input, client_brand_color: '#AaBbCc', short_description: '😀'.repeat(160) }), {});
    assert.deepEqual(Object.keys(validateBrandPreferences({ whatsapp_phone: '9876543210', instagram_username: 'bad..name', client_brand_color: 'purple', short_description: 'x'.repeat(161) })), ['whatsapp_phone', 'instagram_username', 'client_brand_color', 'short_description']);
});

test('quiet-hours validation has no invented default and requires timezone when enabled', () => {
    assert.deepEqual(validateQuietHours({ quiet_hours_enabled: false }), {});
    assert.deepEqual(validateQuietHours({ quiet_hours_enabled: true, quiet_start: '21:00', quiet_end: '08:00', timezone: 'Europe/London' }), {});
    assert.deepEqual(Object.keys(validateQuietHours({ quiet_hours_enabled: true, quiet_start: '24:00', quiet_end: '24:00' })), ['quiet_start', 'quiet_end', 'timezone']);
});

test('watermark placement keeps corner marks inside the preview and repetition is bounded', () => {
    for (const position of ['top-left', 'top-right', 'center', 'bottom-left', 'bottom-right']) {
        const [mark] = watermarkMarks(800, 600, 200, 100, position);
        assert.ok(mark.x - mark.width / 2 >= 0);
        assert.ok(mark.y - mark.height / 2 >= 0);
        assert.ok(mark.x + mark.width / 2 <= 800);
        assert.ok(mark.y + mark.height / 2 <= 600);
    }
    assert.equal(watermarkMarks(800, 600, 200, 100, 'repeated-diagonal').length, 36);
    assert.throws(() => watermarkMarks(0, 600, 200, 100, 'center'), TypeError);
});

test('local preview decoding releases object URLs on success and failure', async () => {
    const released = [];
    const urls = { createObjectURL: () => 'blob:synthetic', revokeObjectURL: value => released.push(value) };
    const imageFactory = () => ({ naturalWidth: 800, naturalHeight: 600, set src(value) { this.onload(); } });
    const image = await loadLocalPreview({ type: 'image/png', size: 100 }, { urls, imageFactory });
    assert.equal(image.naturalWidth, 800);
    await assert.rejects(loadLocalPreview({ type: 'image/png', size: 100 }, { urls, imageFactory: () => ({ set src(value) { this.onerror(); } }) }), TypeError);
    assert.deepEqual(released, ['blob:synthetic', 'blob:synthetic']);
    await assert.rejects(loadLocalPreview({ type: 'image/svg+xml', size: 100 }, { urls, imageFactory }), TypeError);
});

test('watermark rendering is preview-only, bounded and rejects a missing authorized logo', () => {
    const calls = [];
    const context = { drawImage: (...args) => calls.push(args), save() {}, restore() {}, translate() {}, rotate() {}, fillText: (...args) => calls.push(args) };
    const canvas = { getContext: () => context };
    const image = { naturalWidth: 4000, naturalHeight: 3000 };
    const input = { mode: 'text', text: 'Synthetic Studio', font_style: 'serif', size_percent: 25, opacity_percent: 40, color: 'white', position: 'center' };
    renderWatermarkPreview(canvas, image, input);
    assert.match(context.font, /Georgia/);
    assert.equal(canvas.width, 1600);
    assert.equal(canvas.height, 1200);
    assert.equal(calls.length, 2);
    assert.equal(context.globalAlpha, 0.4);
    assert.throws(() => renderWatermarkPreview(canvas, image, { ...input, mode: 'logo' }), TypeError);
    assert.equal(image.naturalWidth, 4000);
});
