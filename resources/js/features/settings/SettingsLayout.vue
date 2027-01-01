<script setup>
import { computed, defineAsyncComponent } from 'vue';
import { settingsNavigation, settingsTabForPath } from './settingsCatalog.js';
import SettingsNavigation from './components/SettingsNavigation.vue';
import SettingsAvailability from './pages/SettingsAvailability.vue';

const props = defineProps({ page: String, api: Object, agency: Object, capabilities: Array, enabled: Boolean, attendancePreferences: Boolean, storageApi: Object });
const emit = defineEmits(['navigate', 'dirty', 'refresh']);
const pages = {
    studio: defineAsyncComponent(() => import('./pages/StudioSettings.vue')),
    people: defineAsyncComponent(() => import('./pages/PeopleSettings.vue')),
    notifications: defineAsyncComponent(() => import('./pages/NotificationSettings.vue')),
    watermark: defineAsyncComponent(() => import('./pages/WatermarkSettings.vue')),
    lists: defineAsyncComponent(() => import('./pages/ListSettings.vue')),
    'activity-log': defineAsyncComponent(() => import('./pages/ActivitySettings.vue')),
};
const tab = computed(() => settingsTabForPath(props.page));
const navigation = computed(() => settingsNavigation(props.capabilities));
const GoogleDriveSettings = defineAsyncComponent(() => import('../administration/components/GoogleDriveSettingsCard.vue'));
</script>

<template>
    <section class="settings-workspace">
        <SettingsNavigation :items="navigation" :active="tab" @navigate="emit('navigate', $event)" />
        <div class="settings-page-content">
            <GoogleDriveSettings v-if="tab?.key === 'google-drive' && navigation.find(item => item.key === tab.key)?.visible && storageApi"
                :storage-api="storageApi" can-view :can-manage="capabilities.includes('agency.settings.update')" />
            <component v-else-if="tab && navigation.find(item => item.key === tab.key)?.visible"
                :is="pages[tab.key] || SettingsAvailability" :key="tab.key" :tab="tab" :api="api" :agency="agency"
                :capabilities="capabilities" :enabled="enabled" :attendance-preferences="attendancePreferences"
                @navigate="emit('navigate', $event)" @dirty="emit('dirty', $event)" @refresh="emit('refresh')" />
        </div>
    </section>
</template>
