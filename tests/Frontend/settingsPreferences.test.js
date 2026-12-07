import assert from 'node:assert/strict';
import { test } from 'node:test';
import { ref } from 'vue';
import { createIdentityApi } from '../../resources/js/services/identityApi.js';
import { useSettingsPreferences } from '../../resources/js/features/settings/composables/useSettingsPreferences.js';

const json = data => new Response(JSON.stringify({ data }), { headers: { 'Content-Type': 'application/json' } });
function fixture(enabled = true) {
    const agency = ref('synthetic-studio-a');
    const calls = [];
    const identityApi = createIdentityApi({
        enabled: true, cookie: () => 'XSRF-TOKEN=synthetic',
        fetchImpl: async (path, options) => {
            calls.push({ path, options });
            if (path === '/sanctum/csrf-cookie') return new Response(null, { status: 204 });
            const input = options.body ? JSON.parse(options.body) : {};
            return json({ revision: options.method === 'PATCH' ? 2 : 1, configured: true,
                short_description: 'Current description', whatsapp_phone: null,
                publication_available: false, quiet_hours_enabled: false,
                delivery_available: false, ...input });
        },
    });
    const preferences = useSettingsPreferences({ identityApi, enabled, agency: () => agency.value });
    return { agency, calls, preferences };
}

test('composed preference forms load only the requested tab through the actual transport', async () => {
    const { preferences, calls } = fixture();
    assert.equal(calls.length, 0);
    await preferences.load('studio');
    assert.deepEqual(calls.map(call => call.path), ['/api/v1/settings/studio']);
    assert.equal(calls[0].options.headers['X-Pixera-Agency'], 'synthetic-studio-a');
    assert.equal(preferences.forms.notifications.loaded.value, false);
    assert.equal(await preferences.load('plan'), false);
    preferences.dispose();
});

test('composed brand save strips read-only flags and uses CSRF, revision and captured agency', async () => {
    const { preferences, calls } = fixture();
    await preferences.load('studio');
    const form = preferences.forms.studio;
    form.draft.value.short_description = 'Updated description';
    form.draft.value.whatsapp_phone = '+44 (7700) 900123';
    await form.save();
    const write = calls.find(call => call.options.method === 'PATCH');
    assert.deepEqual(JSON.parse(write.options.body), {
        short_description: 'Updated description', whatsapp_phone: '+447700900123', expected_revision: 1,
    });
    assert.equal(write.options.headers['X-XSRF-TOKEN'], 'synthetic');
    assert.equal(form.revision.value, 2);
    assert.equal(form.dirty.value, false);
    preferences.dispose();
});

test('composed notification edits cannot submit delivery flags or another user identity', async () => {
    const { preferences, calls } = fixture();
    await preferences.load('notifications');
    const form = preferences.forms.notifications;
    form.draft.value.quiet_hours_enabled = true;
    form.draft.value.delivery_available = true;
    form.draft.value.user_id = 999;
    await form.save();
    const write = calls.find(call => call.options.method === 'PATCH');
    assert.deepEqual(JSON.parse(write.options.body), { quiet_hours_enabled: true, expected_revision: 1 });
    preferences.dispose();
});

test('an agency switch clears loaded configuration across all composed forms', async () => {
    const { preferences, agency } = fixture();
    await preferences.load('studio');
    agency.value = 'synthetic-studio-b';
    assert.equal(preferences.forms.studio.loaded.value, false);
    assert.deepEqual(preferences.forms.studio.draft.value, {});
    preferences.dispose();
});

test('inactive configuration never calls a missing Settings endpoint', async () => {
    const { preferences, calls } = fixture(false);
    assert.equal(await preferences.load('watermark'), false);
    assert.equal(calls.length, 0);
    assert.equal(preferences.forms.watermark.loaded.value, false);
    preferences.dispose();
});
