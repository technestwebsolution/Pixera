<script setup>
import { computed, defineAsyncComponent } from 'vue';
import { settingsNavigation, settingsTabForPath } from './settingsCatalog.js';
import SettingsNavigation from './components/SettingsNavigation.vue';
import SettingsAvailability from './pages/SettingsAvailability.vue';

const props = defineProps({ page: String, api: Object, agency: Object, capabilities: Array, enabled: Boolean, attendancePreferences: Boolean });
const emit = defineEmits(['navigate', 'dirty']);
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
</script>

<template>
    <section class="settings-workspace">
        <SettingsNavigation :items="navigation" :active="tab" @navigate="emit('navigate', $event)" />
        <div class="settings-page-content">
            <component v-if="tab && navigation.find(item => item.key === tab.key)?.visible"
                :is="pages[tab.key] || SettingsAvailability" :key="tab.key" :tab="tab" :api="api" :agency="agency"
                :capabilities="capabilities" :enabled="enabled" :attendance-preferences="attendancePreferences"
                @navigate="emit('navigate', $event)" @dirty="emit('dirty', $event)" />
        </div>
    </section>
</template>
