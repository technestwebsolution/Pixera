<script setup>
import { ref, watch } from 'vue';
import UiPageLink from '../../../components/ui/UiPageLink.vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import UiButton from '../../../components/ui/UiButton.vue';

const props = defineProps({ items: Array, active: Object });
const emit = defineEmits(['navigate']);
const open = ref(false);
const toggle = ref(null);
const icons = {
    studio: 'settings', plan: 'wallet', referrals: 'mail', people: 'people',
    notifications: 'bell', watermark: 'image', lists: 'checklist',
    'google-drive': 'folder', import: 'upload', 'ai-assistant': 'spark', 'activity-log': 'book',
};

function close() {
    if (!open.value) return;
    open.value = false;
    if (toggle.value?.getClientRects().length) toggle.value.focus();
}

function select(item) {
    if (item.key === props.active?.key) close();
    emit('navigate', item.path);
}

watch(() => props.active?.key, close);
</script>

<template>
    <nav class="settings-navigation" aria-label="Settings sections" :data-expanded="open" @keydown.esc="close">
        <UiButton ref="toggle" variant="ghost" class="settings-navigation-toggle"
            :aria-expanded="open" aria-controls="settings-sections" @click="open = !open">
            <AppIcon :name="icons[active?.key] || 'settings'" />
            <span>{{ active?.label || 'Choose a section' }}</span>
            <AppIcon name="chevron" />
        </UiButton>
        <ul id="settings-sections" class="settings-navigation-list">
            <li v-for="item in items" :key="item.key">
                <UiPageLink :href="item.path" :active="item.key === active?.key" :disabled="!item.visible"
                    class="settings-navigation-item" @navigate="select(item)">
                    <AppIcon :name="icons[item.key]" /><span>{{ item.label }}</span>
                </UiPageLink>
            </li>
        </ul>
    </nav>
</template>
