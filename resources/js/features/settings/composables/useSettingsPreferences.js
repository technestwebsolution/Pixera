import { createSettingsApi } from '../api/settingsApi.js';
import { notificationTopics } from '../settingsCatalog.js';
import { normalizeBrandPreferences } from '../settingsValidation.js';
import { useSettingsForm } from './useSettingsForm.js';

const brandFields = ['whatsapp_phone', 'instagram_username', 'client_brand_color', 'short_description', 'about_us', 'show_deliverable_deadlines'];
const watermarkFields = ['mode', 'text', 'font_style', 'position', 'size_percent', 'opacity_percent', 'color'];
const notificationFields = [...notificationTopics, 'quiet_hours_enabled', 'quiet_start', 'quiet_end', 'timezone'];

// No eager requests: the selected page explicitly loads its own form.
export function useSettingsPreferences({ identityApi, enabled = false, agency }) {
    const api = createSettingsApi(identityApi, { enabled, agency });
    const forms = {
        studio: useSettingsForm({
            agency, editableFields: brandFields, load: api.brand,
            save: (input, scope) => api.saveBrand(normalizeBrandPreferences(input), scope),
        }),
        notifications: useSettingsForm({
            agency, editableFields: notificationFields,
            load: api.notifications, save: api.saveNotifications,
        }),
        watermark: useSettingsForm({
            agency, editableFields: watermarkFields,
            load: api.watermark, save: api.saveWatermark,
        }),
    };
    return {
        forms,
        load: tab => forms[tab]?.load() ?? Promise.resolve(false),
        dispose: () => Object.values(forms).forEach(form => form.dispose()),
    };
}
